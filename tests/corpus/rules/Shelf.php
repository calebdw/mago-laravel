<?php

declare(strict_types=1);

namespace Corpus\Rules;

use Illuminate\Database\Eloquent\Model;

final class Shelf extends Model
{
    public static function first(): ?self
    {
        self::query()->where('id', 1);
        // @mago-expect analysis:laravel/eloquent/laravel-model-static-forwarding-to-builder
        self::where('id', 1);
        // @mago-expect analysis:laravel/eloquent/laravel-model-static-forwarding-to-builder
        static::whereKey(1);

        return null;
    }

    public function refreshAll(): void
    {
        // @mago-expect analysis:laravel/eloquent/laravel-model-forwarding-to-builder
        $this->where('id', 1);
        self::first();
    }
}
