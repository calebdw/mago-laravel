<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Its relations do not say what they are to.
 */
final class Review extends Model
{
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class)->whereNotNull('email');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class)->withDefault();
    }

    public function posts()
    {
        return $this->belongsToMany(Post::class);
    }

    public function subject()
    {
        return $this->morphTo();
    }
}
