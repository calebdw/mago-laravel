<?php

declare(strict_types=1);

namespace Corpus\Queries;

use App\Models\Article;
use App\Models\Post;
use App\Models\User;

function declaredByTheModel(): void
{
    \Mago\confirm(User::query(), 'Illuminate\Database\Eloquent\Builder<App\Models\User>');
    \Mago\confirm(User::with('posts'), 'Illuminate\Database\Eloquent\Builder<App\Models\User>');
    \Mago\confirm(User::with('posts')->where('id', 1)->first(), 'App\Models\User|null');
    \Mago\confirm(User::all(), 'Illuminate\Database\Eloquent\Collection<int, App\Models\User>');
    \Mago\confirm(Article::query()->popular(5), 'App\Models\PostBuilder<App\Models\Article>');
    \Mago\confirm(Article::with('author'), 'App\Models\PostBuilder<App\Models\Article>');
    \Mago\confirm(Post::query()->titled('Mago')->recent(), 'Illuminate\Database\Eloquent\Builder<App\Models\Post>');
    \Mago\confirm(User::query()->active()->find(1), 'App\Models\User|null');
}

function counters(User $user): void
{
    \Mago\confirm($user->increment('id'), 'false|int');
    \Mago\confirm($user->decrementQuietly('id', 2), 'int');
}

function forwarded(User $user): void
{
    // @mago-expect analysis:non-documented-method
    User::where('id', 1);
    // @mago-expect analysis:non-documented-method
    $user->where('id', 1);
    // @mago-expect analysis:non-documented-method
    Post::titled('Mago');
    // @mago-expect analysis:non-documented-method
    Article::popular(5);
    // @mago-expect analysis:non-documented-method
    User::active();
}
