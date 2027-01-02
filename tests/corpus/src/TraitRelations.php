<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Topic;

function trait_relations(Topic $topic): void
{
    \Mago\confirm($topic->parent, 'App\Models\Topic|null');
    \Mago\confirm($topic->children, 'Illuminate\Database\Eloquent\Collection<int, App\Models\Topic>');
    \Mago\confirm($topic->children()->first(), 'App\Models\Topic|null');
    Topic::query()->whereHas('children', static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\Topic>'));
    Topic::query()->with(['children' => static fn($query) => \Mago\confirm($query->first(), 'App\Models\Topic|null')]);
}

function unknown_relation(string $name): void
{
    Topic::query()->whereHas($name, static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<Illuminate\Database\Eloquent\Model>'));
}

/** @return \Illuminate\Support\Collection<int, \App\Models\User> */
function without_pivot(\App\Models\Tag $tag): \Illuminate\Support\Collection
{
    return $tag->followers;
}

/** @return \Illuminate\Support\Collection<int, Topic> */
function other_model(\App\Models\Tag $tag): \Illuminate\Support\Collection
{
    // @mago-expect analysis:invalid-return-statement
    return $tag->followers;
}
