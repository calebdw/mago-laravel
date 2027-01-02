<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application as ApplicationContract;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\App;
use Illuminate\Support\ServiceProvider;

/** @param class-string<User> $class */
function containers(Application $app, ApplicationContract $contract, string $class, string $name): void
{
    \Mago\confirm(app('auth'), 'Illuminate\Auth\AuthManager');
    \Mago\confirm(app(Repository::class), 'Illuminate\Contracts\Config\Repository');
    \Mago\confirm(app()->make('auth'), 'Illuminate\Auth\AuthManager');
    \Mago\confirm(resolve('auth'), 'Illuminate\Auth\AuthManager');
    \Mago\confirm($app->makeWith($class), 'App\Models\User');
    \Mago\confirm($contract->make('auth'), 'Illuminate\Auth\AuthManager');
    \Mago\confirm($contract->make($name), 'mixed');
    \Mago\confirm(App::make(Repository::class), 'Illuminate\Contracts\Config\Repository');
    \Mago\confirm(App::get('auth'), 'Illuminate\Auth\AuthManager');
    \Mago\confirm($app->environment(), 'string');
    \Mago\confirm(App::environment('local', 'testing'), 'bool');
    \Mago\confirm(config('app.name', static fn(): int => 5), 'int(5)|string');
}

final class ContainerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        \Mago\confirm($this->app['config'], 'mixed');
        \Mago\confirm($this->app->make('config'), 'Illuminate\Config\Repository');
    }
}
