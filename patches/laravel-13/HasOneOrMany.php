<?php

namespace Illuminate\Database\Eloquent\Relations;

/**
 * @template TRelatedModel of \Illuminate\Database\Eloquent\Model
 * @template TDeclaringModel of \Illuminate\Database\Eloquent\Model
 * @template-covariant TResult
 *
 * @extends \Illuminate\Database\Eloquent\Relations\Relation<TRelatedModel, TDeclaringModel, TResult>
 */
abstract class HasOneOrMany extends \Illuminate\Database\Eloquent\Relations\Relation
{
    /**
     * @param array<string, mixed> $attributes
     * @param string $column
     * @param float|int $default
     * @param float|int $step
     * @param array<string, mixed> $extra
     * @return TRelatedModel
     */
    public function incrementOrCreate(array $attributes, string $column = 'count', $default = 1, $step = 1, array $extra = [])
    {
    }
    /**
     * @param array<string, scalar|object|null>|array<int, array<string, mixed>> $values
     * @param string|array<int, string> $uniqueBy
     * @param ($update is array<int, mixed> ? array<int, string> : array<int|string, mixed>|null) $update
     * @return int
     */
    public function upsert(array $values, $uniqueBy, $update = null)
    {
    }
    /**
     * @param array<string, mixed> $attributes
     * @phpstan-return TRelatedModel
     */
    public function make(array $attributes = [])
    {
    }
    /**
     * Find a model by its primary key or return new instance of the related model.
     *
     * @param  mixed  $id
     * @param  array<int, (string|'*')>  $columns
     * @return ($id is (\Illuminate\Contracts\Support\Arrayable<array-key, mixed>|array<mixed>) ? \Illuminate\Database\Eloquent\Collection<int, TRelatedModel> : TRelatedModel)
     */
    public function findOrNew($id, $columns = ['*'])
    {
    }
    /**
     * Get the first related model record matching the attributes or instantiate it.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $values
     * @return TRelatedModel
     */
    public function firstOrNew(array $attributes = [], array $values = [])
    {
    }
    /**
     * Get the first related record matching the attributes or create it.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $values
     * @return TRelatedModel
     */
    public function firstOrCreate(array $attributes = [], array $values = [])
    {
    }
    /**
     * Attempt to create the record. If a unique constraint violation occurs, attempt to find the matching record.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $values
     * @return TRelatedModel
     *
     * @throws \Illuminate\Database\UniqueConstraintViolationException
     */
    public function createOrFirst(array $attributes = [], array $values = [])
    {
    }
    /**
     * Create or update a related record matching the attributes, and fill it with values.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $values
     * @return TRelatedModel
     */
    public function updateOrCreate(array $attributes = [], array $values = [])
    {
    }
    /**
     * @param array<string, mixed> $attributes
     * @return TRelatedModel
     */
    public function create(array $attributes = [])
    {
    }
    /**
     * @param  array<string, mixed>  $attributes
     * @return TRelatedModel
     */
    public function createQuietly(array $attributes = [])
    {
    }
    /**
     * @param  array<string, mixed>  $attributes
     * @return TRelatedModel
     */
    public function forceCreate(array $attributes = [])
    {
    }
    /**
     * @param  array<string, mixed>  $attributes
     * @return TRelatedModel
     */
    public function forceCreateQuietly(array $attributes = [])
    {
    }
    /**
     * Create a Collection of new instances of the related model.
     *
     * @param  iterable<array<string, mixed>>  $records
     * @return \Illuminate\Database\Eloquent\Collection<int, TRelatedModel>
     */
    public function createMany(iterable $records)
    {
    }
    /**
     * @param  iterable<array<string, mixed>>  $records
     * @return \Illuminate\Database\Eloquent\Collection<int, TRelatedModel>
     */
    public function createManyQuietly(iterable $records)
    {
    }
    /**
     * @param  iterable<array<string, mixed>>  $records
     * @return \Illuminate\Database\Eloquent\Collection<int, TRelatedModel>
     */
    public function forceCreateMany(iterable $records)
    {
    }
    /**
     * @param  iterable<array<string, mixed>>  $records
     * @return \Illuminate\Database\Eloquent\Collection<int, TRelatedModel>
     */
    public function forceCreateManyQuietly(iterable $records)
    {
    }
}
