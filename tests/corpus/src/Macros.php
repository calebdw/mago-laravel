<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Post;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

function macros(Request $request): void
{
    \Mago\confirm(collect([1])->describe('numbers'), 'string');
    \Mago\confirm(Str::shout('hello'), 'string');
    \Mago\confirm($request->tenant(), 'int|null');
    \Mago\confirm(Http::billing(), 'Illuminate\Http\Client\PendingRequest<false>');
    \Mago\confirm(User::query()->active(), 'Illuminate\Database\Eloquent\Builder<App\Models\User>');
    \Mago\confirm(User::active()->first(), 'App\Models\User|null');

    // @mago-expect analysis:too-few-arguments
    Str::shout();
    // @mago-expect analysis:invalid-argument
    Str::shout(5);
}

final class LocalMacro
{
    private string $column = 'title';

    /** @param Builder<Post> $query */
    public function extend(Builder $query): void
    {
        $scope = $this;
        $query->macro('hidden', static fn(Builder $query): Builder => $query->where($scope->column, 'x'));
    }
}

function periods(): void
{
    foreach (CarbonPeriod::every('1 year')->since('2020-01-01')->until('2024-01-01') as $date) {
        \Mago\confirm($date, 'Carbon\CarbonInterface');
    }
}
