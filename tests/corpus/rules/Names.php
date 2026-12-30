<?php

declare(strict_types=1);

namespace Corpus\Rules;

use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** @param Collection<int, User> $users */
function relations(User $user, Collection $users, Model $model, string $name): void
{
    User::with('posts', 'invoices.owner')->with(['posts:id,title', 'invoices' => static fn($query) => $query]);
    User::query()->withCount('posts as total')->withCount(['posts as total' => static fn($query) => $query]);
    User::query()->whereHas('posts')->with($name)->with([$name]);
    $user->load(['invoices' => ['owner:id']]);
    $model->load('anything');
    $users->load('posts');

    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    User::with('psots');
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    User::query()->with(['posts', 'invoices.onwer']);
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    User::query()->with('posts', 'psots:id');
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    User::query()->whereHas('psots');
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    User::query()->withCount('psots as total');
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    User::query()->whereHas('invoices', static fn($query) => $query->whereHas('onwer'));
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    User::query()->with('getInitialsAttribute');
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    $user->posts()->whereHas('psots');
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    $user->load(['invoices' => ['onwer' => static fn($query) => $query]]);
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    $user->loadSum(column: 'id', relations: 'psots');
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    $user->posts()->with('psots');
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    $users->loadMissing('psots');
}

function configNames(Factory $files): void
{
    Storage::disk('local');
    Storage::disk();
    DB::connection('sqlite::read');

    // @mago-expect analysis:laravel/eloquent/laravel-undefined-config-name
    Storage::disk('s4');
    // @mago-expect analysis:laravel/eloquent/laravel-undefined-config-name
    $files->disk('s4');
    // @mago-expect analysis:laravel/eloquent/laravel-undefined-config-name
    Cache::store('rediss');
    // @mago-expect analysis:laravel/eloquent/laravel-undefined-config-name
    DB::connection('mysqll');
    // @mago-expect analysis:laravel/eloquent/laravel-undefined-config-name
    Auth::guard('wbe');
}

function makes(): void
{
    new Post(['title' => 'Mago']);
    Post::query()->make();
    // @mago-expect analysis:laravel/eloquent/laravel-model-make
    Post::make(['title' => 'Mago']);
}
