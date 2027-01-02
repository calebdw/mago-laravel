<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** @implements Scope<Model> */
final class ArchivingScope implements Scope
{
    /** @param Builder<covariant Model> $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->whereNull('archived_at');
    }

    /** @param Builder<covariant Model> $builder */
    public function extend(Builder $builder): void
    {
        $builder->macro('withArchived', fn(Builder $query): Builder => $query->withoutGlobalScope($this));
        $builder->macro('archive', static fn(Builder $query, string $reason): int => $query->update(['note' => $reason]));
    }
}
