<?php

declare(strict_types=1);

namespace Corpus;

use Illuminate\Support\Collection;
use App\Models\Post;
use App\Models\User;

function pluck(User $user): void
{
    \Mago\confirm(User::pluck('name'), 'Illuminate\Support\Collection<int, string>');
    \Mago\confirm(User::query()->pluck('users.email', 'id'), 'Illuminate\Support\Collection<int, null|string>');
    \Mago\confirm(User::query()->pluck('status', 'name'), 'Illuminate\Support\Collection<string, enum(App\Status)>');
    \Mago\confirm($user->posts()->pluck('title'), 'Illuminate\Support\Collection<int, string>');
    \Mago\confirm(User::query()->get()->pluck('score'), 'Illuminate\Support\Collection<int, int>');
    \Mago\confirm(Post::all()->pluck('user.name'), 'Illuminate\Support\Collection<int, null|string>');
    \Mago\confirm(collect([['id' => 1, 'name' => 'Caleb']])->pluck('name'), "Illuminate\Support\Collection<int, string('Caleb')>");

    \Mago\confirm(User::where('id', 1)->value('email'), 'null|string');
    \Mago\confirm(User::query()->pluck('missing'), 'Illuminate\Support\Collection<array-key, mixed>');
}

/** @return Collection<int, string> */
function plucked_names(): Collection
{
    return User::query()->pluck('name', 'id');
}
