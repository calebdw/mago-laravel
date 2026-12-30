<?php

declare(strict_types=1);

namespace Corpus\Rules;

use App\Models\Post;
use App\Models\User;

function allowed(User $user): void
{
    User::query()->where('id', 1);
    User::with('posts');
    User::all();
    $user->posts()->where('id', 1);
    $user->newQuery()->where('id', 1);
    $user->load('posts');
    $user->save();
    $user->increment('id');
}

function forwarded(User $user, Post $post): void
{
    // @mago-expect analysis:laravel/eloquent/laravel-model-static-forwarding-to-builder
    \Mago\confirm(User::where('id', 1)->first(), 'App\Models\User|null');
    // @mago-expect analysis:laravel/eloquent/laravel-model-static-forwarding-to-builder
    Post::titled('Mago');
    // @mago-expect analysis:laravel/eloquent/laravel-model-static-forwarding-to-builder
    Post::recent();
    // @mago-expect analysis:laravel/eloquent/laravel-model-static-forwarding-to-builder
    User::active();

    // @mago-expect analysis:laravel/eloquent/laravel-model-forwarding-to-builder
    $user->where('id', 1);
    // @mago-expect analysis:laravel/eloquent/laravel-model-forwarding-to-builder
    $user->with('posts');
    // @mago-expect analysis:laravel/eloquent/laravel-model-forwarding-to-builder
    $user->whereEmail('a');
    // @mago-expect analysis:laravel/eloquent/laravel-model-forwarding-to-builder
    $post->recent();
}
