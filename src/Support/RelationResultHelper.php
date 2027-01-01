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
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ObjectProperty;
use Mago\Sdk\Analyzer\Type\ObjectShapeType;

use function is_a;

/**
 * Knows what a relation holds: a model, or a collection of them.
 */
final class RelationResultHelper
{
    private const SINGLE = [BelongsTo::class, HasOne::class, HasOneThrough::class, MorphOne::class];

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

        $types = [];
        foreach ($related->atomicTypes as $model) {
            $types[] = $model instanceof NamedObjectType && is_a($model->name, Model::class, allow_string: true)
                ? $this->builderHelper->getCollectionType($this->addPivot($model, $relation), $codebase)
                : Type::namedObject(Collection::class, Type::int(), Type::namedObject(Model::class));
        }

        return TypeParser::union(...$types);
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
}
