<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\Reversed;
use App\Status;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** @property numeric-string $documented */
class User extends Authenticatable
{
    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<Article, $this> */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /** @return HasOne<Post, $this> */
    public function latestPost(): HasOne
    {
        return $this->hasOne(Post::class);
    }

    /** @return HasOneThrough<Invoice, Post, $this> */
    public function postInvoice(): HasOneThrough
    {
        return $this->hasOneThrough(Invoice::class, Post::class);
    }

    public function getInitialsAttribute(): string
    {
        return 'CW';
    }

    /** @return Attribute<string, int> */
    protected function displayName(): Attribute
    {
        return Attribute::make(static fn(mixed $_): string => 'name', static fn(int $value): int => $value);
    }

    /** @return Attribute<int, never> */
    protected function score(): Attribute
    {
        return Attribute::get(static fn(mixed $_): int => 1);
    }

    /** @return Attribute<never, string> */
    protected function name(): Attribute
    {
        return Attribute::set(static fn(string $value): string => $value);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'secret' => Reversed::class,
            'seen_at' => 'immutable_datetime',
            'settings' => 'array',
            'status' => Status::class,
        ];
    }
}
