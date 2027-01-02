<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Comment;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait Counts
{
    /** @return HasMany<Comment, $this> */
    public function counted(): HasMany
    {
        // @mago-expect analysis:mixed-return-statement
        return $this->hasMany(Comment::class);
    }

    public function count(): string
    {
        $this->getKey();
        // @mago-expect analysis:non-existent-method
        $this->missing();
        $this->timestamps = false;
        var_dump($this->children);
        // @mago-expect analysis:non-existent-property
        $this->missing = 'Counted';
        // @mago-expect analysis:non-existent-class-constant,no-value
        echo self::MISSING;

        return self::COUNTED;
    }

    public static function countAll(): void
    {
        self::query();
        static::whereKey(1);
    }
}
