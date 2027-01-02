<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Follow;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** @param Collection<int, User> $users */
function collectionProxies(Collection $users): void
{
    \Mago\confirm($users->map->email, 'Illuminate\Support\Collection<int, null|string>');
    \Mago\confirm($users->map->getKey(), 'Illuminate\Support\Collection<int, mixed>');
    \Mago\confirm($users->map->fresh(), 'Illuminate\Support\Collection<int, App\Models\User|null>');
    \Mago\confirm($users->each->delete(), 'Illuminate\Database\Eloquent\Collection<int, App\Models\User>');
    \Mago\confirm($users->reject->email->first(), 'App\Models\User|null');
    \Mago\confirm($users->flatMap->posts, 'Illuminate\Support\Collection<array-key, App\Models\Post>');
    \Mago\confirm($users->flatMap->posts(), 'Illuminate\Support\Collection<array-key, App\Models\Post>');
    \Mago\confirm($users->keyBy->email, 'Illuminate\Database\Eloquent\Collection<string, App\Models\User>');
    \Mago\confirm($users->groupBy->email, 'Illuminate\Database\Eloquent\Collection<string, Illuminate\Database\Eloquent\Collection<int, App\Models\User>>');
    \Mago\confirm($users->contains->email, 'bool');
    \Mago\confirm($users->sum->id, 'int');
    \Mago\confirm($users->max->id, 'non-negative-int');

    // @mago-expect analysis:non-documented-property
    \Mago\confirm($users->map->emial, 'mixed');
    // @mago-expect analysis:non-documented-method
    $users->map->nope();
}

function pivots(Tag $tag): void
{
    \Mago\confirm($tag->followers->first()?->pivot->isMuted(), 'bool|null');
    \Mago\confirm($tag->followers()->get()->first()?->pivot->isMuted(), 'bool|null');
    \Mago\confirm(
        $tag->belongsToMany(User::class)->using(Follow::class)->as('follow'),
        'Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\User, App\Models\Tag, App\Models\Follow, string(\'follow\')>',
    );
    foreach ($tag->followers as $user) {
        \Mago\confirm($user->pivot, 'App\Models\Follow');
        \Mago\confirm($user->email, 'null|string');
    }
    User::all()->groupBy('name')->map->mapWithKeys(static function ($user) {
        \Mago\confirm($user, 'App\Models\User');

        return [$user->name => $user->id];
    });
}

/** @return \Illuminate\Support\Collection<int, string> */
function general_items(): \Illuminate\Support\Collection
{
    return collect(['draft', 'sent']);
}

/** @return \Illuminate\Support\Collection<string, array{size: int, paid: bool}> */
function general_shapes(): \Illuminate\Support\Collection
{
    return collect(['a', 'b'])->mapWithKeys(static fn(string $name): array => [$name => ['size' => 2, 'paid' => true]]);
}

/** @return \Illuminate\Support\Collection<int, string> */
function other_items(): \Illuminate\Support\Collection
{
    // @mago-expect analysis:invalid-return-statement
    return collect([1, 'sent']);
}

function named_pivots(Tag $tag): void
{
    \Mago\confirm($tag->pages, 'App\Models\PostCollection<int, App\Models\Post&object{placement: App\Models\Follow}>');
    \Mago\confirm($tag->pages()->get(), 'App\Models\PostCollection<int, App\Models\Post&object{placement: App\Models\Follow}>');
    \Mago\confirm($tag->pages()->firstOrFail()->placement, 'App\Models\Follow');
    \Mago\confirm($tag->pages()->where('id', 1)->first()?->placement, 'App\Models\Follow|null');
    \Mago\confirm($tag->pages()->findOrFail(1)->placement, 'App\Models\Follow');
    \Mago\confirm($tag->pages()->find([1]), 'App\Models\PostCollection<int, App\Models\Post&object{placement: App\Models\Follow}>');
    \Mago\confirm($tag->pages()->findOr(1, static fn(): int => 5), '(App\Models\Post&object{placement: App\Models\Follow})|int(5)');
    \Mago\confirm($tag->pages()->paginate()->items(), 'array<int, App\Models\Post&object{placement: App\Models\Follow}>');
    \Mago\confirm($tag->belongsToMany(Tag::class)->as('link')->firstOrFail()->link, 'Illuminate\Database\Eloquent\Relations\Pivot');
}
