<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ObjectProperty;
use Mago\Sdk\Analyzer\Type\ObjectShapeType;

use function array_map;
use function array_pop;
use function count;
use function explode;
use function implode;
use function is_a;
use function str_ends_with;
use function strlen;
use function substr;

final class ModelRelationHelper
{
    private const SINGLE = [BelongsTo::class, HasOne::class, HasOneThrough::class, MorphOne::class];

    public function __construct(
        private readonly ModelBuilderHelper $builderHelper,
    ) {}

    public function getProperty(string $class, string $property, Codebase $codebase): ?PropertyType
    {
        // `withCount('posts')` and `withExists('posts')` add these.
        foreach (['_count' => Type::nonNegativeInt(), '_exists' => Type::bool()] as $suffix => $type) {
            if (!str_ends_with($property, $suffix)) {
                continue;
            }

            $relation = substr($property, 0, -strlen($suffix));
            $exists =
                $this->getRelations($class, Str::camel($relation), $codebase) !== []
                || $this->getRelations($class, $relation, $codebase) !== [];

            return $exists ? new PropertyType($type) : null;
        }

        $types = [];
        foreach ($this->getRelations($class, $property, $codebase) as $relation) {
            $types[] = $this->getResultType($relation, $codebase);
        }

        return $types === [] ? null : new PropertyType(TypeParser::union(...$types));
    }

    /** Follows a path such as `posts.comments` to the model it ends at. */
    public function getRelated(NamedObjectType $model, string $path, Codebase $codebase): ?NamedObjectType
    {
        foreach (explode('.', $path) as $name) {
            $relations = $this->getRelations($model->name, $name, $codebase);
            $related = count($relations) === 1 ? $relations[0]->parameters[0]->atomicTypes ?? [] : [];
            if (
                count($related) !== 1
                || !$related[0] instanceof NamedObjectType
                || !is_a($related[0]->name, Model::class, allow_string: true)
            ) {
                return null;
            }

            $model = $related[0];
        }

        return $model;
    }

    /** Follows a path such as `posts.comments` to its last relation. */
    public function getRelation(NamedObjectType $model, string $path, Codebase $codebase): ?Type
    {
        $names = explode('.', $path);
        $name = array_pop($names);
        $parent = $names === [] ? $model : $this->getRelated($model, implode('.', $names), $codebase);
        $relations = $parent === null ? [] : $this->getRelations($parent->name, $name, $codebase);
        if ($parent === null || count($relations) !== 1) {
            return null;
        }

        // Outside of the model `$this` is just the model.
        $parameters = array_map(static function (Type $type) use ($parent): Type {
            $declared = $type->atomicTypes[0];
            $isThis = $declared instanceof NamedObjectType && ($declared->isThis || $declared->static);

            return $isThis ? TypeParser::plainObject($parent->name) : $type;
        }, $relations[0]->parameters ?? []);

        return Type::namedObject($relations[0]->name, ...$parameters);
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

    /** Only a pivot of the application's own, as every model is taken to have a plain one. */
    private function addPivot(NamedObjectType $model, NamedObjectType $relation): NamedObjectType
    {
        $pivot = $relation->parameters[2] ?? null;
        $class = $pivot->atomicTypes[0] ?? null;
        if (
            $pivot === null
            || !is_a($relation->name, BelongsToMany::class, allow_string: true)
            || !$class instanceof NamedObjectType
            || $class->name === Pivot::class
        ) {
            return $model;
        }

        $accessor = ($relation->parameters[3] ?? null)?->getLiteralString() ?? 'pivot';

        return new NamedObjectType(
            $model->name,
            $model->parameters,
            $model->variances,
            $model->static,
            $model->isThis,
            [
                ...($model->intersections ?? []),
                new ObjectShapeType([new ObjectProperty($accessor, optional: false, type: $pivot)], sealed: false),
            ],
            $model->remappedParameters,
        );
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
                ? $this->builderHelper->getCollectionType($this->addPivot($model, $relation), $codebase)
                : Type::namedObject(Collection::class, Type::int(), Type::namedObject(Model::class));
        }

        return TypeParser::union(...$types);
    }
}
