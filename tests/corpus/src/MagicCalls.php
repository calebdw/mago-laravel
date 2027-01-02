<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

function magic_calls(): void
{
    \Mago\confirm(redirect('/')->withError('No'), 'Illuminate\Http\RedirectResponse');
    \Mago\confirm(view('welcome')->withUser(1)->render(), 'string');
    \Mago\confirm(DB::table('users')->whereEmail('a@b.c')->count(), 'non-negative-int');
    \Mago\confirm(DB::table('users')->whereNameAndEmail('a', 'b')->whereId(1), 'Illuminate\Database\Query\Builder');
    // @mago-expect analysis:non-documented-method
    // @mago-expect analysis:mixed-assignment
    $unknown = redirect('/')->wit('No');
}
