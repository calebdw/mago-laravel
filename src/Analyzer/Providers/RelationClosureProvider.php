<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\RelationQueryHelper;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\QueriesRelationships;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mago\Sdk\Analyzer\CallableSignatureOverride;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_map;
use function in_array;
use function preg_match;
use function str_contains;
use function str_ends_with;
use function strtolower;

/**
 * Gives the closure of `whereHas()` and the like a query for the related model.
 */
final class RelationClosureProvider implements
    CallableSignatureOverride,
    CallableSignatureProvider,
    MethodReturnTypeProvider
{
    private const METHODS = [
        'has',
        'whereHas',
        'orWhereHas',
        'doesntHave',
        'whereDoesntHave',
        'orWhereDoesntHave',
        'whereRelation',
        'orWhereRelation',
        'whereDoesntHaveRelation',
        'orWhereDoesntHaveRelation',
    ];

    /** These pass the closure to `with()` too, which gives it the relation itself. */
    private const EAGER = ['withWhereHas', 'withWhereRelation'];

    private const MORPH = [
        'hasMorph',
        'doesntHaveMorph',
        'whereHasMorph',
        'orWhereHasMorph',
        'whereDoesntHaveMorph',
        'orWhereDoesntHaveMorph',
        'whereMorphRelation',
        'orWhereMorphRelation',
        'whereMorphDoesntHaveRelation',
        'orWhereMorphDoesntHaveRelation',
    ];

    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly RelationQueryHelper $queries,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([ModelCallProvider::QUERIES, Builder::class, QueriesRelationships::class] as $class) {
            foreach ([...self::METHODS, ...self::EAGER, ...self::MORPH] as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $invocation = $context->invocation;
        $receiver = $invocation->receiverType->atomicTypes[0] ?? null;
        $model = $receiver instanceof NamedObjectType ? $this->calls->getModel($receiver, $context->codebase) : null;
        $method = $context->codebase->getMethod(Builder::class, $invocation->name);
        $closure = $model === null ? null : $this->getClosure($model, $invocation, $context->codebase);
        if ($closure === null || $method === null) {
            return null;
        }

        return new EffectiveCallableSignature(
            array_map(
                fn(ParameterMetadata $parameter): CallableParameter => new CallableParameter(
                    $parameter->name,
                    $this->getParameterType($parameter, $closure),
                    hasDefault: $parameter->flags->contains(MetadataFlags::HAS_DEFAULT),
                ),
                $method->parameters,
            ),
            displayName: 'Builder::' . $method->originalName,
        );
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return null;
    }

    private function getClosure(NamedObjectType $model, Invocation $invocation, Codebase $codebase): ?Type
    {
        $expression = $invocation->getArgument(0, '$relation', 'relation')->expression ?? '';
        $hint = self::getHint($invocation);
        if (in_array($invocation->name, array_map(strtolower(...), self::MORPH), strict: true)) {
            return $this->getMorphClosure($model, $invocation, $hint, $codebase);
        }

        // A call like `$user->posts()` has a type that says what it is a relation to.
        if (str_ends_with($expression, ')')) {
            return null;
        }

        $relation = self::getName($expression);
        if ($relation === null) {
            return RelationQueryHelper::createClosure(self::anyQuery());
        }

        $query = $this->queries->getBuilder($model, $relation, $hint, $codebase);
        if ($query === null || !in_array($invocation->name, array_map(strtolower(...), self::EAGER), strict: true)) {
            return $query === null ? null : RelationQueryHelper::createClosure($query);
        }

        $loaded = $this->queries->getRelation($model, $relation, $hint, $codebase);

        return RelationQueryHelper::createClosure($loaded === null ? $query : Type::union($query, $loaded));
    }

    /**
     * Mago reads the models from `[Post::class, Video::class]` itself. Without
     * them, as in `'*'` or `'post'`, it can be any model the relation allows.
     *
     * @param list<string> $hint
     */
    private function getMorphClosure(
        NamedObjectType $model,
        Invocation $invocation,
        array $hint,
        Codebase $codebase,
    ): ?Type {
        $types = $invocation->getArgument(1, '$types', 'types')->expression ?? '$';
        if (str_contains($types, '::') && $hint !== [] && !in_array('Builder', $hint, strict: true)) {
            // The types may well have this builder, but their names cannot be resolved from here.
            return RelationQueryHelper::createClosure(Type::never(), Type::string());
        }

        if (str_contains($types, '::') || str_contains($types, '$') || str_contains($types, '(')) {
            return null;
        }

        $relation = self::getName($invocation->getArgument(0, '$relation', 'relation')->expression ?? '');
        $query = $relation === null ? null : $this->queries->getBuilder($model, $relation, $hint, $codebase);

        return RelationQueryHelper::createClosure($query ?? self::anyQuery(), Type::string());
    }

    /** Laravel says that it is a query for the same model, which a relation rarely is. */
    private static function anyQuery(): Type
    {
        return Type::namedObject(Builder::class, TypeParser::plainObject(Model::class));
    }

    /** @return list<string> */
    private static function getHint(Invocation $invocation): array
    {
        foreach ($invocation->arguments as $argument) {
            $hint = RelationQueryHelper::readHint($argument->expression);
            if ($hint !== []) {
                return $hint;
            }
        }

        return [];
    }

    /** Mago asks for the signature before it types the arguments, so only their source is known. */
    private static function getName(string $expression): ?string
    {
        $matches = [];

        return preg_match('/^([\'"])([\w.]+)(?::[\w, ]*)?\1$/', $expression, $matches) === 1 ? $matches[2] : null;
    }

    private function getParameterType(ParameterMetadata $parameter, Type $closure): ?Type
    {
        return match ($parameter->name) {
            '$relation' => Type::union(Type::string(), TypeParser::plainObject(Relation::class)),
            '$types' => Type::union(Type::string(), Type::array(TypeParser::arrayKey(), Type::string())),
            '$callback' => Type::union($closure, Type::null()),
            '$column' => Type::union(
                $closure,
                Type::string(),
                Type::array(TypeParser::arrayKey(), Type::mixed()),
                Type::namedObject(Expression::class),
            ),
            default => $parameter->type?->type,
        };
    }
}
