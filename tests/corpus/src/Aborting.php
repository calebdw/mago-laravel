<?php

declare(strict_types=1);

use App\Models\User;

function aborting(?User $a, ?User $b, ?User $c, ?User $d, ?User $e, int|string $f): void
{
    abort_unless($a, 404);
    \Mago\confirm($a, 'App\Models\User');
    abort_if(!$b, 404);
    \Mago\confirm($b, 'App\Models\User');
    abort_if($c === null, 404);
    \Mago\confirm($c, 'App\Models\User');
    throw_unless($d, 'Nobody');
    \Mago\confirm($d, 'App\Models\User');
    throw_if($e === null, LogicException::class);
    \Mago\confirm($e, 'App\Models\User');
    abort_unless(is_int($f), 404);
    \Mago\confirm($f, 'int');
}

function aborting_result(?User $user): User
{
    return throw_unless($user, 'Nobody');
}
