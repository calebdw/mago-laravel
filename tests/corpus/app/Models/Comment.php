<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Comment extends Model
{
    protected static string $builder = PostBuilder::class;

    protected static string $collectionClass = PostCollection::class;

    /** @return MorphTo<Model, $this> */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @template TModel of Model
     *
     * @param class-string<TModel>|null $class
     *
     * @return ($class is null ? static : TModel)
     */
    public function copyAs(?string $class = null): Model
    {
        return $class === null ? $this : $class::query()->firstOrFail();
    }
}
