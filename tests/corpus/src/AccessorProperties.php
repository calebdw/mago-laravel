<?php

declare(strict_types=1);

namespace App;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class User extends Model
{
    /** @return Attribute<string, int> */
    protected function displayName(): Attribute
    {
        throw new RuntimeException();
    }

    /** @return Attribute<int, never> */
    protected function score(): Attribute
    {
        throw new RuntimeException();
    }

    /** @return Attribute<never, string> */
    protected function secret(): Attribute
    {
        throw new RuntimeException();
    }
}

class Administrator extends User {}

function acceptsString(string $value): void {}

function acceptsInt(int $value): void {}

function exercise(User $user, Administrator $administrator): void
{
    acceptsString($user->display_name);
    $user->display_name = 42;

    // @mago-expect analysis:invalid-property-assignment-value
    $user->display_name = 'invalid';

    acceptsInt($user->score);

    // @mago-expect analysis:invalid-property-write
    $user->score = 1;

    $user->secret = 'value';

    // @mago-expect analysis:invalid-property-read
    // @mago-expect analysis:no-value
    acceptsString($user->secret);

    acceptsString($administrator->display_name);
}
