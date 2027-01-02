<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Post;
use App\Models\Tag;
use App\Models\User;

/** @param list<int> $ids */
function staticCalls(array $ids): void
{
    \Mago\confirm(User::where('name', 'Caleb'), 'Illuminate\Database\Eloquent\Builder<App\Models\User>');
    \Mago\confirm(User::where('name', 'Caleb')->first(), 'App\Models\User|null');
    \Mago\confirm(User::whereNull('email')->orderBy('name')->firstOrFail(), 'App\Models\User');
    \Mago\confirm(User::find(1), 'App\Models\User|null');
    \Mago\confirm(User::find($ids), 'Illuminate\Database\Eloquent\Collection<int, App\Models\User>');
    \Mago\confirm(User::findOrFail(1), 'App\Models\User');
    \Mago\confirm(User::firstOr(static fn(): string => 'none'), "App\Models\User|string('none')");
    \Mago\confirm(User::count(), 'non-negative-int');
    \Mago\confirm(User::create(['name' => 'Caleb']), 'App\Models\User');

    // @mago-expect analysis:too-few-arguments
    User::where();

    // @mago-expect analysis:non-documented-method
    User::missing();
}

function instanceCalls(User $user): void
{
    \Mago\confirm($user->where('name', 'Caleb'), 'Illuminate\Database\Eloquent\Builder<App\Models\User>');
    \Mago\confirm($user->increment('documented'), 'int');
}

function ownMethods(Tag $tag): void
{
    \Mago\confirm(Tag::find(1), 'string');
    \Mago\confirm($tag->latest()->first(), 'App\Models\Post|null');
}

function paginated(): void
{
    \Mago\confirm(
        Post::query()->paginate()->through(static fn(Post $post): string => $post->title),
        'Illuminate\Pagination\LengthAwarePaginator<int, string>',
    );
}
