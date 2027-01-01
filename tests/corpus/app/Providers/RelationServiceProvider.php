<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Invoice;
use App\Models\Post;
use App\Models\Tag;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\ServiceProvider;

final class RelationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->callAfterResolving(Gate::class, static fn($gate) => \Mago\confirm($gate, 'Illuminate\Contracts\Auth\Access\Gate'));
        $this->callAfterResolving('gate', static fn($gate) => \Mago\confirm($gate, 'mixed'));
        $this->callAfterResolving(Kernel::class, static fn(ConsoleKernel $kernel) => $kernel->addCommands([]));
        $this->app->afterResolving(Kernel::class, static fn(ConsoleKernel $kernel) => $kernel->addCommands([]));
        // @mago-expect analysis:invalid-argument
        $this->app->afterResolving(Kernel::class, static fn(User $kernel) => $kernel->save());
        $this->app->resolving(User::class, static fn($user) => \Mago\confirm($user, 'App\Models\User'));
        $this->app->extend(User::class, static function ($user, $app): User {
            \Mago\confirm($user, 'App\Models\User');
            \Mago\confirm($app, 'Illuminate\Foundation\Application');

            return $user;
        });
    }

    public function boot(): void
    {
        User::resolveRelationUsing('topics', static fn(User $user) => $user->hasMany(Topic::class));
        User::resolveRelationUsing('favoriteTopic', static function ($user) {
            \Mago\confirm($user, 'App\Models\User');

            return $user->belongsTo(Topic::class);
        });
        User::resolveRelationUsing('labels', static fn(User $user) => $user->belongsToMany(Tag::class));
        User::resolveRelationUsing('broken', static fn(): string => 'broken');
        User::resolveRelationUsing('firstInvoice', static fn(User $user) => $user->hasOneThrough(Invoice::class, Post::class));
    }
}
