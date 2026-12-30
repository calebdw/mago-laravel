<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

class Reaction extends Model
{
    /**
     * @param Builder $query
     *
     * @return PostBuilder<$this>
     */
    public function newEloquentBuilder($query): PostBuilder
    {
        return new PostBuilder($query);
    }

    /**
     * @param array<array-key, Model> $models
     *
     * @return PostCollection<array-key, $this>
     */
    public function newCollection(array $models = []): PostCollection
    {
        /** @var array<array-key, $this> $models */
        return new PostCollection($models);
    }
}
