<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Article;
use App\Models\Comment;
use App\Models\Invoice;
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

function dynamicWheres(User $user): void
{
    User::query()->whereEmail('a')->whereSeenAt(null)->whereNameOrEmail('a', 'b')->whereDocumentedAndIdOrName(1, 2, 'c');
    User::whereEmail('a');
    $user->posts()->whereUserId(1);

    // @mago-expect analysis:non-documented-method
    User::query()->whereEmial('a');
    // @mago-expect analysis:non-documented-method
    User::query()->whereNameOrTitle('a', 'b');
    // @mago-expect analysis:non-documented-method
    User::whereDropped(true);
    // @mago-expect analysis:non-documented-method
    $user->posts()->whereEmail('a');
}

/** @param class-string<Post> $class */
function morphQueries(string $class): void
{
    Comment::query()->whereHasMorph('commentable', User::class, static function ($query, $type): void {
        \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\User>');
        \Mago\confirm($type, 'string');

        // @mago-expect analysis:non-documented-method
        $query->whereEmial('a');
    });
    Comment::query()->whereHasMorph('commentable', [User::class, Post::class], static function ($query): void {
        \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\Post|App\Models\User>');
    });
    Comment::query()->whereHasMorph('commentable', $class, static function ($query): void {
        \Mago\confirm($query->recent()->first(), 'App\Models\Post|null');
    });
    Comment::query()->whereHasMorph('commentable', '*', static fn($query) => $query->whereAnything(1));
    Comment::query()->whereHasMorph('commentable', Invoice::class, static function ($query): void {
        \Mago\confirm($query->paid(), 'App\Models\InvoiceBuilder');
    });
}

function methodsOfGlobalScopes(): void
{
    \Mago\confirm(Article::query()->withArchived(), 'App\Models\PostBuilder<App\Models\Article>');
    \Mago\confirm(Article::withArchived(), 'App\Models\PostBuilder<App\Models\Article>');
    \Mago\confirm(Article::query()->where('id', 1)->archive('old'), 'int');
}
