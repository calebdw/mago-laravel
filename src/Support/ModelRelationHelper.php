<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function count;
use function is_a;
use function rescue;
use function str_ends_with;
use function substr;

final class ModelRelationHelper
{
    private const SINGLE = [BelongsTo::class, HasOne::class, HasOneThrough::class, MorphOne::class];

    public function __construct(
        private readonly ModelHelper $modelHelper,
    ) {}

    public function getProperty(string $class, string $property, Codebase $codebase): ?PropertyType
    {
        if (str_ends_with($property, '_count')) {
            $relation = substr($property, 0, -6);
            $exists =
                $this->getRelations($class, Str::camel($relation), $codebase) !== []
                || $this->getRelations($class, $relation, $codebase) !== [];

            return $exists ? new PropertyType(Type::nonNegativeInt()) : null;
        }

        $types = [];
        foreach ($this->getRelations($class, $property, $codebase) as $relation) {
            $types[] = $this->getResultType($relation, $codebase);
        }

        return $types === [] ? null : new PropertyType(TypeParser::union(...$types));
    }

    /** @return list<NamedObjectType> */
    private function getRelations(string $class, string $method, Codebase $codebase): array
    {
        $relations = [];
        foreach ($codebase->getMethod($class, $method)?->returnType?->type->atomicTypes ?? [] as $atomicType) {
            if (!$atomicType instanceof NamedObjectType || !is_a($atomicType->name, Relation::class, true)) {
                return [];
            }

            $relations[] = $atomicType;
        }

        return $relations;
    }

    private function getResultType(NamedObjectType $relation, Codebase $codebase): Type
    {
        $related = $relation->parameters[0] ?? Type::namedObject(Model::class);

        foreach (self::SINGLE as $single) {
            if (is_a($relation->name, $single, true)) {
                return $relation->parameters[2] ?? TypeParser::nullable($related);
            }
        }

        $types = [];
        foreach ($related->atomicTypes as $model) {
            $types[] = $this->getCollectionType(
                $model instanceof NamedObjectType ? $model->name : Model::class,
                $codebase,
            );
        }

        return TypeParser::union(...$types);
    }

    private function getCollectionType(string $model, Codebase $codebase): Type
    {
        $instance = $this->modelHelper->getModelInstance($model);
        $collection = $instance === null
            ? Collection::class
            : rescue(static fn() => $instance->newCollection()::class, Collection::class, report: false);

        return match (count($codebase->getClass($collection)->templates ?? [])) {
            0 => Type::namedObject($collection),
            1 => Type::namedObject($collection, Type::namedObject($model)),
            default => Type::namedObject($collection, Type::int(), Type::namedObject($model)),
        };
    }
}
