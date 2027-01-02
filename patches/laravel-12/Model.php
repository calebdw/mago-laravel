<?php

namespace Illuminate\Database\Eloquent;

/**
 * @implements \ArrayAccess<string, mixed>
 * @implements \Illuminate\Contracts\Support\Arrayable<string, mixed>
 */
abstract class Model implements \Illuminate\Contracts\Support\Arrayable, \ArrayAccess, \Illuminate\Contracts\Support\CanBeEscapedWhenCastToString, \Illuminate\Contracts\Broadcasting\HasBroadcastChannel, \Illuminate\Contracts\Support\Jsonable, \JsonSerializable, \Illuminate\Contracts\Queue\QueueableEntity, \Stringable, \Illuminate\Contracts\Routing\UrlRoutable
{
    /**
     * @var list<string>
     */
    protected $with = [];
    /**
     * @var list<string>
     */
    protected $withCount = [];
    /**
     * Update the model in the database.
     *
     * @param  array{touch?: bool|null}  $options
     * @return bool
     */
    public function save(array $options = [])
    {
    }
    /**
     * Update the model in the database.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int|string, mixed>  $options
     * @return bool
     */
    public function update(array $attributes = [], array $options = [])
    {
    }
    /**
     * @param array<string, mixed> $attributes
     * @param array<int|string, mixed> $options
     * @return bool
     * @throws \Throwable
     */
    public function updateOrFail(array $attributes = [], array $options = [])
    {
    }
    /**
     * @param array<string, mixed> $attributes
     * @param array<int|string, mixed> $options
     * @return bool
     */
    public function updateQuietly(array $attributes = [], array $options = [])
    {
    }
    /**
     * @param array<string>|string|null $attributes
     * @return bool
     */
    public function isDirty($attributes = null)
    {
    }
    /**
     * @param array<string>|string|null $attributes
     * @return bool
     */
    public function isClean($attributes = null)
    {
    }
    /**
     * @param array<string>|string|null $attributes
     * @return bool
     */
    public function wasChanged($attributes = null)
    {
    }
    /**
     * @param string $key
     * @return mixed
     */
    public function getAttribute($key)
    {
    }
    /**
     * @param string $key
     * @param mixed $value
     * @return mixed
     */
    public function setAttribute($key, $value)
    {
    }
    /**
     * @param array<string, mixed> $attributes
     * @return $this
     * @throws \Illuminate\Database\Eloquent\MassAssignmentException
     */
    public function fill(array $attributes)
    {
    }
    /**
     * @param array<string, mixed> $attributes
     * @return $this
     */
    public function forceFill(array $attributes)
    {
    }
    /** @return \Illuminate\Database\Eloquent\Builder<static> */
    public static function query()
    {
    }
    /** @return \Illuminate\Database\Eloquent\Builder<static> */
    public function newQuery()
    {
    }
    /** @return \Illuminate\Database\Eloquent\Builder<static> */
    public function newModelQuery()
    {
    }
    /** @return \Illuminate\Database\Eloquent\Builder<static> */
    public function newQueryWithoutRelationships()
    {
    }
    /** @return \Illuminate\Database\Eloquent\Builder<static> */
    public function newQueryWithoutScopes()
    {
    }
    /**
     * @param \Illuminate\Database\Eloquent\Scope|string $scope
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function newQueryWithoutScope($scope)
    {
    }
    /**
     * @param array<mixed>|int|string $ids
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function newQueryForRestoration($ids)
    {
    }
    /**
     * Begin querying a model with eager loading.
     *
     * @param  string|array<int|string, (\Closure)|string|array<int|string, string>>  $relations
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public static function with($relations)
    {
    }
    /**
     * Eager load relations on the model.
     *
     * @template TRelations of array<array-key, array<mixed>|\Closure|string>|string
     *
     * @param array<array-key, mixed>|string $relations
     * @return $this
     */
    public function load($relations)
    {
    }
    /**
     * Eager load relations on the model if they are not already eager loaded.
     *
     * @template TRelations of array<array-key, array<mixed>|\Closure|string>|string
     *
     * @param array<array-key, mixed>|string $relations
     * @return $this
     */
    public function loadMissing($relations)
    {
    }
    /**
     * Convert the model instance to an array.
     *
     * @return array<string, mixed>
     */
    public function toArray()
    {
    }
}
/**
 * @template TModel of Model
 */
class ModelNotFoundException extends \Illuminate\Database\RecordsNotFoundException
{
    /**
     * Set the affected Eloquent model and instance ids.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     * @param  array<int, int|string>|int|string  $ids
     * @return $this
     */
    public function setModel($model, $ids = [])
    {
    }
}
