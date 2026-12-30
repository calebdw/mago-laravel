<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Post;
use App\Models\User;

function scopes(User $user): void
{
    \Mago\confirm(Post::titled('Mago'), 'Illuminate\Database\Eloquent\Builder<App\Models\Post>');
    \Mago\confirm(Post::recent()->titled('Mago')->first(), 'App\Models\Post|null');
    \Mago\confirm(Post::query()->recent(30), 'Illuminate\Database\Eloquent\Builder<App\Models\Post>');
    \Mago\confirm(Post::whereTitle('Mago'), 'Illuminate\Database\Eloquent\Builder<App\Models\Post>');
    \Mago\confirm($user->posts()->recent()->first(), 'App\Models\Post|null');

    // @mago-expect analysis:too-few-arguments
    Post::titled();

    // @mago-expect analysis:invalid-argument
    Post::query()->recent('yesterday');
}

function softDeletes(): void
{
    \Mago\confirm(Post::withTrashed()->first(), 'App\Models\Post|null');
    \Mago\confirm(Post::query()->onlyTrashed()->restore(), 'int');

    // @mago-expect analysis:non-documented-method
    User::query()->withTrashed();
}
