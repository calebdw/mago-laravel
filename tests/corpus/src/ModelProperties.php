<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Post;
use App\Models\User;

function columns(User $user): void
{
    \Mago\confirm($user->id, 'non-negative-int');
    \Mago\confirm($user->email, 'null|string');
    \Mago\confirm($user->role, "string('admin')|string('member')");
    \Mago\confirm($user->created_at, 'Illuminate\Support\Carbon|null');
    \Mago\confirm($user->documented, 'numeric-string');

    // @mago-expect analysis:non-documented-property
    $user->dropped;

    // @mago-expect analysis:invalid-property-assignment-value
    $user->email = 42;
}

function casts(User $user): void
{
    \Mago\confirm($user->status, 'enum(App\Status)');
    \Mago\confirm($user->settings, 'array<array-key, mixed>');
    \Mago\confirm($user->secret, 'non-empty-string');
    \Mago\confirm($user->seen_at, 'Carbon\CarbonImmutable|null');

    $user->seen_at = '2026-01-01';
}

function accessors(User $user): void
{
    \Mago\confirm($user->initials, 'string');
    \Mago\confirm($user->display_name, 'string');
    \Mago\confirm($user->name, 'string');
    \Mago\confirm($user->score, 'int');

    $user->display_name = 42;

    // @mago-expect analysis:invalid-property-assignment-value
    $user->display_name = 'invalid';

    // @mago-expect analysis:invalid-property-write
    $user->score = 1;
}

function relations(User $user, Post $post): void
{
    \Mago\confirm($user->posts, 'App\Models\PostCollection<int, App\Models\Post>');
    \Mago\confirm($user->posts_count, 'non-negative-int');
    \Mago\confirm($user->posts_exists, 'bool');
    \Mago\confirm($user->latestPost, 'App\Models\Post|null');
    \Mago\confirm($post->user, 'App\Models\User|null');
}
