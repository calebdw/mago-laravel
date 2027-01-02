<?php

declare(strict_types=1);

namespace Corpus;

use DB;
use Eloquent;
use Str;

final class Aliased extends Eloquent {}

function aliases(): void
{
    \Mago\confirm(DB::table('users'), 'Illuminate\Database\Query\Builder');
    \Mago\confirm(Str::slug('a b'), 'string');
    \Mago\confirm(\Auth::user(), 'App\Models\User|null');
    \Mago\confirm(Aliased::query()->first(), 'Corpus\Aliased|null');
}
