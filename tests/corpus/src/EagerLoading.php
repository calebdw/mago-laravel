<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** @param Collection<int, User> $users */
function eagerLoading(User $user, Collection $users): void
{
    User::query()->with(['latestPost', 'posts:id,title' => static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Relations\HasMany<App\Models\Post, App\Models\User>')]);
    User::query()->with(['invoices.owner' => static function ($query): void {
        \Mago\confirm($query, 'Illuminate\Database\Eloquent\Relations\BelongsTo<App\Models\User, App\Models\Invoice, App\Models\User|null>');
    }]);
    User::query()->with(['invoices' => ['owner' => static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Relations\BelongsTo<App\Models\User, App\Models\Invoice, App\Models\User|null>')]]);
    User::with(['posts' => static fn($query) => \Mago\confirm($query->recent()->first(), 'App\Models\Post|null')]);
    $user->load(['posts' => static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Relations\HasMany<App\Models\Post, App\Models\User>')]);
    $users->loadMissing(['posts' => static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Relations\HasMany<App\Models\Post, App\Models\User>')]);
    $user->posts()->with(['user' => static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Relations\BelongsTo<App\Models\User, App\Models\Post, App\Models\User|null>')]);

    User::query()->withCount(['posts as total' => static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\Post>')]);
    User::query()->withSum(['invoices' => static fn($query) => \Mago\confirm($query->paid(), 'App\Models\InvoiceBuilder')], 'id');
    User::withCount(['posts' => static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\Post>')]);
    $user->loadCount(['posts' => static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\Post>')]);

    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    User::query()->with(['unknown' => static fn($query) => \Mago\confirm($query, 'mixed')]);
    $user->load('posts', 'invoices');
}
