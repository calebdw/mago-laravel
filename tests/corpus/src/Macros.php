<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\User;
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
