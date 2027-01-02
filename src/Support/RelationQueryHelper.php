<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\CallableSignature;
use Mago\Sdk\Analyzer\Type\CallableType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_map;
use function array_values;
use function class_basename;
use function explode;
use function in_array;
use function is_a;
use function preg_match;
use function preg_replace;

/**
 * Describes the query that a closure for a relation gets.
 *
 * Mago forgets which model a query is for when the closure asks for a parent of
 * its class, as in `whereHas('posts', fn (Builder $query) => ...)` for a model
 * with a `PostBuilder`. So the query is described by the class it asks for.
 */
final class RelationQueryHelper
{
    public function __construct(
        private readonly ModelBuilderHelper $builders,
        private readonly ModelRelationHelper $relations,
    ) {}

    /**
     * The classes a closure asks for, without their namespace.
     *
     * @return list<string>
     */
    public static function readHint(string $closure): array
    {
        $matches = [];
        $found = preg_match(
            '/^\s*(?:static\s+)?(?:fn|function)\s*&?\s*\(\s*([\w\\\\|?\s]+?)\s*&?\$/i',
            $closure,
            $matches,
        );
        $hint = $found === 1 ? (string) preg_replace('/[\s?]+/', replacement: '', subject: $matches[1]) : '';

        return $hint === '' ? [] : array_map(class_basename(...), explode('|', $hint));
    }

    /** @param list<string> $hint */
    public function getBuilder(NamedObjectType $model, string $path, array $hint, Codebase $codebase): ?Type
    {
        $related = $this->relations->getRelated($model, $path, $codebase);

        return $related === null ? null : $this->getBuilderOf($related, $hint, $codebase);
    }

    /** @param list<string> $hint */
    public function getBuilderOf(NamedObjectType $model, array $hint, Codebase $codebase): Type
    {
        $class = class_basename($this->builders->getBuilderClass($model->name));

        return in_array('Builder', $hint, strict: true) && !in_array($class, $hint, strict: true)
            ? Type::namedObject(Builder::class, Type::fromAtomic($model))
            : $this->builders->getBuilderType($model, $codebase);
    }

    /** @param list<string> $hint */
    public function getRelation(NamedObjectType $model, string $path, array $hint, Codebase $codebase): ?Type
    {
        $type = $this->relations->getRelation($model, $path, $codebase);
        $relation = $type->atomicTypes[0] ?? null;
        if (
            !$relation instanceof NamedObjectType
            || !in_array('Relation', $hint, strict: true)
            || in_array(class_basename($relation->name), $hint, strict: true)
        ) {
            return $type;
        }

        $declaring = is_a($relation->name, HasOneOrManyThrough::class, allow_string: true) ? 2 : 1;

        return Type::namedObject(
            Relation::class,
            $relation->parameters[0] ?? TypeParser::plainObject(Model::class),
            $relation->parameters[$declaring] ?? TypeParser::plainObject(Model::class),
            Type::mixed(),
        );
    }

    public static function createClosure(Type ...$arguments): Type
    {
        return Type::fromAtomic(
            new CallableType(
                new CallableSignature(
                    pure: false,
                    closure: true,
                    parameters: array_map(
                        static fn(Type $argument): CallableParameter => new CallableParameter('$query', $argument),
                        array_values($arguments),
                    ),
                    returnType: Type::mixed(),
                    source: null,
                    constraints: [],
                ),
                alias: null,
            ),
        );
    }
}
