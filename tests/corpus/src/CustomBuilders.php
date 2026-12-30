<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Article;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\User;

/** @param list<int> $ids */
function customBuilders(array $ids): void
{
    \Mago\confirm(Article::query(), 'App\Models\PostBuilder<App\Models\Article>');
    \Mago\confirm(Article::where('id', 1)->popular(5)->first(), 'App\Models\Article|null');
    \Mago\confirm(Article::popular(5), 'App\Models\PostBuilder<App\Models\Article>');
    \Mago\confirm(Article::averageLikes(), 'float');
    \Mago\confirm(Article::find(1), 'App\Models\Article|null');
    \Mago\confirm(Article::find($ids), 'App\Models\PostCollection<int, App\Models\Article>');

    // @mago-expect analysis:invalid-argument
    Article::popular('many');
}

/** @param list<int> $ids */
function customCollections(User $user, array $ids): void
{
    \Mago\confirm(Post::all(), 'App\Models\PostCollection<int, App\Models\Post>');
    \Mago\confirm(Post::query()->get(), 'App\Models\PostCollection<int, App\Models\Post>');
    \Mago\confirm(Post::query()->findOrFail($ids), 'App\Models\PostCollection<int, App\Models\Post>');
    \Mago\confirm(Post::query()->findOrFail(1), 'App\Models\Post');
    \Mago\confirm($user->posts()->get(), 'App\Models\PostCollection<int, App\Models\Post>');
}

function otherDeclarations(): void
{
    \Mago\confirm(Comment::popular(5), 'App\Models\PostBuilder<App\Models\Comment>');
    \Mago\confirm(Comment::query()->get(), 'App\Models\PostCollection<int, App\Models\Comment>');
    \Mago\confirm(Reaction::popular(5), 'App\Models\PostBuilder<App\Models\Reaction>');
    \Mago\confirm(Reaction::query()->get(), 'App\Models\PostCollection<int, App\Models\Reaction>');
}
