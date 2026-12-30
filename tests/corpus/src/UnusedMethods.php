<?php

declare(strict_types=1);

namespace Corpus;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

final class UnusedMethods extends Model
{
    /** @return Attribute<string, never> */
    protected function summary(): Attribute
    {
        return Attribute::get(static fn(): string => '');
    }

    /** @param Builder<$this> $query */
    protected function scopeRecent(Builder $query): void
    {
        $query->where('id', 1);
    }

    /** @param Builder<$this> $query */
    #[Scope]
    protected function popular(Builder $query): void
    {
        $query->where('id', 1);
    }

    protected function getLegacyAttribute(): string
    {
        return '';
    }

    // @mago-expect analysis:unused-method
    protected function forgotten(): void {}

    /** @return Attribute<string, never> */
    // @mago-expect analysis:unused-method
    private function unreachable(): Attribute
    {
        return Attribute::get(static fn(): string => '');
    }
}
