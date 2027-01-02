<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use PhpToken;
use ReflectionMethod;

use function array_key_exists;
use function array_slice;
use function file;
use function implode;
use function in_array;
use function is_a;
use function is_string;
use function method_exists;
use function preg_match;
use function rescue;
use function strcasecmp;
use function strtolower;

use const T_COMMENT;
use const T_DOC_COMMENT;
use const T_RETURN;

/**
 * Finds out what a relation is to when it does not say so, as in
 * `public function author(): BelongsTo`, by asking a model without data for it.
 */
final class PlainRelationHelper
{
    private const PATTERN = '/\$this\s*->\s*(?:has(?:One|Many)(?:Through)?|belongsTo(?:Many)?|morph(?:One|Many|To|ToMany|edByMany))\s*\(/i';

    /** @var array<string, NamedObjectType|null> */
    private array $relations = [];

    public function __construct(
        private readonly ModelHelper $models,
        private readonly RelationTypeHelper $types,
    ) {}

    public function find(string $class, string $name, Codebase $codebase): ?NamedObjectType
    {
        $declaration = $codebase->getDeclaringMethod($class, $name);
        if ($declaration === null || !self::isPlain($declaration)) {
            return null;
        }

        $key = strtolower($class . '::' . $name);

        return array_key_exists($key, $this->relations)
            ? $this->relations[$key]
            : ($this->relations[$key] = $this->resolve($class, $name));
    }

    private static function isPlain(FunctionLikeMetadata $method): bool
    {
        $types = $method->returnType?->type->atomicTypes ?? [];
        foreach ($types as $type) {
            if (
                !$type instanceof NamedObjectType
                || !is_a($type->name, Relation::class, allow_string: true)
                || !self::isUnknown($type->parameters[0] ?? null)
            ) {
                return false;
            }
        }

        return true;
    }

    /** Mago fills in what is missing, which makes it a relation to any model. */
    private static function isUnknown(?Type $related): bool
    {
        $model = $related->atomicTypes[0] ?? null;

        return $model === null || $model instanceof NamedObjectType && strcasecmp($model->name, Model::class) === 0;
    }

    private function resolve(string $class, string $name): ?NamedObjectType
    {
        $model = $this->models->getModelInstance($class);
        if ($model === null || !method_exists($model, $name)) {
            return null;
        }

        $method = new ReflectionMethod($model, $name);
        if (!self::isCallable($method)) {
            return null;
        }

        /** @var mixed $relation */
        $relation = rescue(static fn(): mixed => Relation::noConstraints(
            static fn(): mixed => $method->invoke($model),
        ), report: false);

        return $relation instanceof Relation ? $this->types->describe($relation, $model) : null;
    }

    /** With more than one `return` it may depend on the data, which there is none of. */
    private static function isCallable(ReflectionMethod $method): bool
    {
        $file = $method->getFileName();
        if (
            !is_string($file)
            || $method->isStatic()
            || $method->getNumberOfParameters() > 0
            || $method->getDeclaringClass()->getName() === Model::class
        ) {
            return false;
        }

        $start = (int) $method->getStartLine() - 1;
        $lines = array_slice((array) file($file), $start, (int) $method->getEndLine() - $start);

        $code = '';
        $returns = 0;
        foreach (PhpToken::tokenize('<?php ' . implode('', $lines)) as $token) {
            $code .= in_array($token->id, [T_COMMENT, T_DOC_COMMENT], strict: true) ? ' ' : $token->text;
            $returns += $token->id === T_RETURN ? 1 : 0;
        }

        return $returns === 1 && preg_match(self::PATTERN, $code) === 1;
    }
}
