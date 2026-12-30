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
