<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[CollectedBy(PostCollection::class)]
class Post extends Model
{
    use SoftDeletes;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<$this> $query */
    public function scopeTitled(Builder $query, string $title): void
    {
        $query->where('title', $title);
    }

    /** @param Builder<$this> $query */
    #[Scope]
    protected function recent(Builder $query, int $days = 7): void
    {
        $query->where('created_at', '>', $days);
    }
}
