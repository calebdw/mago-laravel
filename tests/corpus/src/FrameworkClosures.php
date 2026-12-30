<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class FrameworkClosures extends User
{
    protected static function booted(): void
    {
        self::created(static function ($user): void {
            \Mago\confirm($user, 'Corpus\FrameworkClosures');
        });
        self::deleting(static fn(self $user): bool => $user->exists);
        self::registerModelEvent('saved', static fn(Model $user): bool => $user->exists);
    }
}

function framework_closures(User $user, Container $container, Application $application): void
{
    User::saving(static fn($user) => \Mago\confirm($user, 'App\Models\User'));

    DB::table('users')->leftJoin('posts', static function ($join): void {
        \Mago\confirm($join, 'Illuminate\Database\Query\JoinClause');
    });
    User::query()->join('posts', static fn($join) => \Mago\confirm($join, 'Illuminate\Database\Query\JoinClause'));
    $user->latestPost()->ofMany(['id' => 'max'], static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\Post>'));
    $user->posts()->one()->ofMany('id', static fn($query) => \Mago\confirm($query->recent()->first(), 'App\Models\Post|null'));
    $user->latestPost()->ofMany('id', 'min');
    User::query()->leftJoin('posts', 'posts.user_id', '=', 'users.id');
    DB::table('users')->where(static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Query\Builder'));
    DB::table('users')->whereExists(static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Query\Builder'));
    Rule::exists('users')->where(static fn($query) => \Mago\confirm($query, 'Illuminate\Database\Query\Builder'));

    $container->bind(User::class, static function ($app): User {
        \Mago\confirm($app, 'Illuminate\Foundation\Application');

        return new User();
    });
    $application->singleton(User::class, static fn(Application $app): User => $app->make(User::class));
    $application->singleton(User::class);
}
