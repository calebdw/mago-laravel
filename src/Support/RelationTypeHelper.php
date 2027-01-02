<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use ReflectionProperty;

use function in_array;
use function property_exists;

/**
 * Describes a real relation as a type, such as `HasMany<Post, User>`.
 */
final class RelationTypeHelper
{
    public function describe(Relation $relation, Model $model): NamedObjectType
    {
        // Without a row there is no telling what a `morphTo()` is about.
        $related = TypeParser::plainObject(
            $relation instanceof MorphTo ? Model::class : $relation->getRelated()::class,
        );
        $parameters = [$related];
        if ($relation instanceof HasOneThrough || $relation instanceof HasManyThrough) {
            $parameters[] = TypeParser::plainObject($relation->getParent()::class);
        }

        $parameters[] = TypeParser::plainObject($model::class);
        $isSingle =
            $relation instanceof BelongsTo
            || $relation instanceof HasOne
            || $relation instanceof HasOneThrough
            || $relation instanceof MorphOne;
        if ($isSingle) {
            $parameters[] = self::hasDefault($relation) ? $related : TypeParser::nullable($related);
        }

        $isPlain =
            !$relation instanceof BelongsToMany
            || in_array($relation->getPivotClass(), [Pivot::class, MorphPivot::class], strict: true)
            && $relation->getPivotAccessor() === 'pivot';
        if (!$isPlain) {
            $parameters[] = TypeParser::plainObject($relation->getPivotClass());
            $parameters[] = Type::literalString($relation->getPivotAccessor());
        }

        return new NamedObjectType(
            $relation::class,
            $parameters,
            variances: null,
            static: false,
            isThis: false,
            intersections: null,
            remappedParameters: false,
        );
    }

    /** With `withDefault()` there is always a model. */
    private static function hasDefault(Relation $relation): bool
    {
        if (!property_exists($relation, 'withDefault')) {
            return false;
        }

        /** @var mixed $default */
        $default = (new ReflectionProperty($relation, 'withDefault'))->getValue($relation);

        return !in_array($default, [null, false, []], strict: true);
    }
}
