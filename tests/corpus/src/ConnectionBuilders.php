<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;

function connection_builder(): void
{
    \Mago\confirm(DB::table('invoices')->forQuarter(2), 'Illuminate\Database\Query\Builder');
    \Mago\confirm(User::query()->forQuarter(2), 'Illuminate\Database\Eloquent\Builder<App\Models\User>');
    // @mago-expect analysis:invalid-argument
    DB::table('invoices')->forQuarter('two');
}

function macro_columns(Invoice $invoice): void
{
    \Mago\confirm($invoice->approved_at, 'null|string');
    \Mago\confirm($invoice->approved_by, 'non-negative-int');
    \Mago\confirm($invoice->approved_note, 'string');
}

function builder_contract(Builder $query): void
{
    \Mago\confirm($query->whereName('x'), 'Illuminate\Contracts\Database\Eloquent\Builder');
}

function container_properties(Application $app): void
{
    \Mago\confirm($app->config, 'Illuminate\Config\Repository');
    // @mago-expect analysis:non-documented-property
    \Mago\confirm($app->nothing_bound, 'mixed');
}

function save_collection(\App\Models\Tag $tag): void
{
    $users = User::query()->limit(2)->get();
    \Mago\confirm($tag->followers()->saveMany($users), 'Illuminate\Database\Eloquent\Collection<int, App\Models\User>');
}

function proxy_with_null(?User $one, ?User $two): void
{
    \Mago\confirm(collect([$one, $two])->each->touch(), 'Illuminate\Support\Collection<int, App\Models\User|null>');
}

/** @param \Illuminate\Support\Collection<int, \App\Models\Comment> $comments */
function proxy_templates(\Illuminate\Support\Collection $comments): void
{
    \Mago\confirm($comments->map->copyAs(User::class), 'Illuminate\Support\Collection<int, App\Models\User>');
    \Mago\confirm($comments->map->copyAs(), 'Illuminate\Support\Collection<int, App\Models\Comment>');
}
