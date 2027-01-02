<?php

declare(strict_types=1);

namespace Corpus\Rules;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\ServiceProvider;

final class Gauge
{
    public function __construct(
        public mixed $first,
        public mixed $second = null,
    ) {}

    public function read(): string
    {
        return 'read';
    }
}

final class GaugeProvider extends ServiceProvider
{
    #[\Override]
    public function register(): void
    {
        $this->app->bind(Gauge::class, static fn(Application $app): Gauge => new Gauge($app));
        $this->app->bind(Gauge::class, static fn(Application $app): Gauge => new Gauge($app->make('request')));
        $this->app->scoped(Gauge::class, static fn(Application $app): Gauge => new Gauge($app['request']));
        $this->app->bind(Gauge::class, fn(): Gauge => new Gauge($this->app->make('files')));
        $this->app->singleton(Gauge::class);

        // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
        $this->app->singleton(Gauge::class, fn(): Gauge => new Gauge($this->app));
        // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
        $this->app->bind(Gauge::class, fn(): Gauge => new Gauge($this->app));
        // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
        $this->app->scoped(Gauge::class, fn(): Gauge => new Gauge($this->app->make('request')));
        // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
        $this->app->singleton(static fn(Application $app): Gauge => new Gauge($app));
        $this->app->singletonIf(Gauge::class, static function (Application $app): Gauge {
            // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
            $gauge = new Gauge($app);

            return $gauge;
        });
    }
}

function octane(Application $app, bool $flag): void
{
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge($a['session']));
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge($a->make('cache')));
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge($a->make(Repository::class)->get('app.name')));
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge(static fn(): Application => $a));
    $app->singleton(Gauge::class, static fn(Application $a): Closure => static fn(): Gauge => new Gauge($a));
    $app->singleton('reading', static fn(Application $a): string => (new Gauge($a))->read());

    // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge('name', $a));
    // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge(second: $a, first: 'name'));
    // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge($a->make('request')));
    // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge($a->get(id: 'config')));
    // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge($a[Request::class]));
    // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge($a->makeWith(Request::class, [])));
    // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
    $app->singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge($a[$flag ? 'request' : Repository::class]));
    // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
    $app->singleton(concrete: static fn(Application $a): Gauge => new Gauge($a), abstract: Gauge::class);
    // @mago-expect analysis:laravel/eloquent/laravel-octane-compatibility
    App::singleton(Gauge::class, static fn(Application $a): Gauge => new Gauge($a));
}
