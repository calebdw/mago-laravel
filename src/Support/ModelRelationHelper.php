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

use function is_a;
use function str_ends_with;
use function substr;

final class ModelRelationHelper
{
    private const SINGLE = [BelongsTo::class, HasOne::class, HasOneThrough::class, MorphOne::class];

    public function __construct(
        private readonly ModelBuilderHelper $builderHelper,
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
        foreach ($codebase->getDeclaringMethod($class, $method)?->returnType?->type->atomicTypes ?? [] as $atomicType) {
            if (
                !$atomicType instanceof NamedObjectType || !is_a($atomicType->name, Relation::class, allow_string: true)
            ) {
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
            if (is_a($relation->name, $single, allow_string: true)) {
                return $relation->parameters[2] ?? TypeParser::nullable($related);
            }
        }

        $types = [];
        foreach ($related->atomicTypes as $model) {
            $types[] = $model instanceof NamedObjectType && is_a($model->name, Model::class, allow_string: true)
                ? $this->builderHelper->getCollectionType($model, $codebase)
                : Type::namedObject(Collection::class, Type::int(), Type::namedObject(Model::class));
        }

        return TypeParser::union(...$types);
    }
}
