<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\User;

function dynamic_relations(User $user): void
{
    \Mago\confirm($user->topics, 'Illuminate\Database\Eloquent\Collection<int, App\Models\Topic>');
    \Mago\confirm($user->topics(), 'Illuminate\Database\Eloquent\Relations\HasMany<App\Models\Topic, App\Models\User>');
    \Mago\confirm($user->topics()->first(), 'App\Models\Topic|null');
    \Mago\confirm($user->topics_count, 'non-negative-int');
    \Mago\confirm($user->favoriteTopic, 'App\Models\Topic|null');
    \Mago\confirm($user->favoriteTopic()->first(), 'App\Models\Topic|null');
    \Mago\confirm($user->labels, 'Illuminate\Database\Eloquent\Collection<int, App\Models\Tag>');
    \Mago\confirm($user->labels()->get(), 'Illuminate\Database\Eloquent\Collection<int, App\Models\Tag&object{pivot: Illuminate\Database\Eloquent\Relations\Pivot}>');
    \Mago\confirm($user->firstInvoice, 'App\Models\Invoice|null');
    \Mago\confirm($user->postInvoice, 'App\Models\Invoice|null');
    // @mago-expect analysis:non-documented-property
    \Mago\confirm($user->broken, 'mixed');
    User::query()->whereHas('topics', static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\Topic>'));
    User::query()->with(['topics' => static fn($query) => \Mago\confirm($query->first(), 'App\Models\Topic|null')]);
}
