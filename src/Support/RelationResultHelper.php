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
use Illuminate\Support\Collection as BaseCollection;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ObjectProperty;
use Mago\Sdk\Analyzer\Type\ObjectShapeType;
use ReflectionClass;

use function array_key_exists;
use function count;
use function is_a;
use function is_subclass_of;
use function rescue;
use function str_starts_with;

/**
 * Knows what a relation holds: a model, or a collection of them.
 */
final class RelationResultHelper
{
    private const SINGLE = [BelongsTo::class, HasOne::class, HasOneThrough::class, MorphOne::class];

    /** @var array<string, bool> */
    private array $single = [];

    public function __construct(
        private readonly ModelBuilderHelper $builderHelper,
    ) {}

    public function getType(NamedObjectType $relation, Codebase $codebase): Type
    {
        $related = $relation->parameters[0] ?? Type::namedObject(Model::class);

        foreach (self::SINGLE as $single) {
            if (!is_a($relation->name, $single, allow_string: true)) {
                continue;
            }

            // A relation through another model names that one as well.
            $result = $single === HasOneThrough::class ? 3 : 2;

            return $relation->parameters[$result] ?? TypeParser::nullable($related);
        }

        if ($this->isSingle($relation->name)) {
            return TypeParser::nullable($related);
        }

        $types = [];
        foreach ($related->atomicTypes as $model) {
            $types[] = $model instanceof NamedObjectType && is_a($model->name, Model::class, allow_string: true)
                ? $this->builderHelper->getCollectionType($this->addPivot($model, $relation), $codebase)
                : Type::namedObject(Collection::class, Type::int(), Type::namedObject(Model::class));
        }

        return TypeParser::union(...$types);
    }

    /** A relation of a package does not say so, but it does start with a model or a collection. */
    private function isSingle(string $class): bool
    {
        if (array_key_exists($class, $this->single)) {
            return $this->single[$class];
        }

        if (str_starts_with($class, 'Illuminate\\') || !is_subclass_of($class, Relation::class)) {
            return $this->single[$class] = false;
        }

        return $this->single[$class] = rescue(
            static function () use ($class): bool {
                $model = new class extends Model {};
                $relation = (new ReflectionClass($class))->newInstanceWithoutConstructor();
                $relation->initRelation([$model], relation: 'related');

                return $model->relationLoaded('related') && !$model->getRelation('related') instanceof BaseCollection;
            },
            rescue: false,
            report: false,
        );
    }

    /**
     * The model of a relation with its pivot, as in `User&object{pivot: Membership}`.
     *
     * @return NamedObjectType|null Null for a plain `pivot`, as every model is taken to have one.
     */
    public function getPivotModel(NamedObjectType $relation): ?NamedObjectType
    {
        $models = $relation->parameters[0]->atomicTypes ?? [];
        $model = count($models) === 1 ? $models[0] : null;
        if (!$model instanceof NamedObjectType || !is_a($model->name, Model::class, allow_string: true)) {
            return null;
        }

        $withPivot = $this->addPivot($model, $relation);

        return $withPivot === $model ? null : $withPivot;
    }

    private function addPivot(NamedObjectType $model, NamedObjectType $relation): NamedObjectType
    {
        $pivot = $relation->parameters[2] ?? null;
        $class = $pivot->atomicTypes[0] ?? null;
        if (
            $pivot === null
            || !is_a($relation->name, BelongsToMany::class, allow_string: true)
            || !$class instanceof NamedObjectType
        ) {
            return $model;
        }

        $name = $relation->parameters[3] ?? null;
        $accessor = $name === null ? 'pivot' : $name->getLiteralString();
        if ($accessor === null || $accessor === 'pivot' && $class->name === Pivot::class) {
            return $model;
        }

        return new NamedObjectType(
            $model->name,
            $model->parameters,
            $model->variances,
            $model->static,
            $model->isThis,
            [
                ...($model->intersections ?? []),
                new ObjectShapeType([new ObjectProperty($accessor, optional: false, type: $pivot)], sealed: true),
            ],
            $model->remappedParameters,
        );
    }
}
