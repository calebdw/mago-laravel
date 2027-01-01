<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Closure;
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

use function array_change_key_case;
use function array_key_exists;
use function class_parents;
use function in_array;
use function is_array;
use function rescue;
use function strtolower;

/**
 * Knows the relations that an application adds with `resolveRelationUsing()`.
 */
final class DynamicRelationHelper
{
    /** @var array<string, NamedObjectType|null> */
    private array $relations = [];

    public function __construct(
        private readonly ModelHelper $models,
    ) {}

    /** @param string $name In any case, as Mago reports the names of methods in lowercase. */
    public function find(string $class, string $name): ?NamedObjectType
    {
        $key = strtolower($class . '::' . $name);

        return array_key_exists($key, $this->relations)
            ? $this->relations[$key]
            : ($this->relations[$key] = $this->resolve($class, strtolower($name)));
    }

    private function resolve(string $class, string $name): ?NamedObjectType
    {
        // This boots the application, which is what registers them.
        $model = $this->models->getModelInstance($class);
        $resolver = $model === null ? null : $this->getResolver($model, $name);
        if ($model === null || $resolver === null) {
            return null;
        }

        /** @var mixed $relation */
        $relation = rescue(static fn(): mixed => $resolver($model), report: false);

        // Without a row there is no telling what a `morphTo()` is about.
        return $relation instanceof Relation && !$relation instanceof MorphTo
            ? $this->describe($relation, $model)
            : null;
    }

    private function getResolver(Model $model, string $name): ?Closure
    {
        /** @var mixed $registered */
        $registered = (new ReflectionProperty(Model::class, 'relationResolvers'))->getValue();
        if (!is_array($registered)) {
            return null;
        }

        foreach ([$model::class, ...class_parents($model)] as $class) {
            /** @var mixed $resolvers */
            $resolvers = $registered[$class] ?? [];
            /** @var mixed $resolver */
            $resolver = is_array($resolvers) ? array_change_key_case($resolvers)[$name] ?? null : null;
            if ($resolver instanceof Closure) {
                return $resolver;
            }
        }

        return null;
    }

    private function describe(Relation $relation, Model $model): NamedObjectType
    {
        $related = TypeParser::plainObject($relation->getRelated()::class);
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
            $parameters[] = TypeParser::nullable($related);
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
}
