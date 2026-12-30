<p align="center">
  <img src="docs/assets/mago-laravel.webp" alt="Mago Laravel" width="640">
</p>

<p align="center">
  <strong>Teaches <a href="https://mago.carthage.software/">Mago</a> about <a href="https://laravel.com">Laravel</a>'s magic</strong>
</p>

<p align="center">
  <a href="https://packagist.org/packages/calebdw/mago-laravel"><img src="https://img.shields.io/packagist/v/calebdw/mago-laravel.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/calebdw/mago-laravel"><img src="https://badge.laravel.cloud/badge/calebdw/mago-laravel" alt="Laravel Compatibility"></a>
  <a href="https://packagist.org/packages/calebdw/mago-laravel"><img src="https://badge.laravel.cloud/php-badge/calebdw/mago-laravel" alt="PHP Compatibility"></a>
  <a href="https://packagist.org/packages/calebdw/mago-laravel"><img src="https://img.shields.io/packagist/dt/calebdw/mago-laravel.svg" alt="Total Downloads"></a>
  <a href="https://github.com/calebdw/mago-laravel/actions/workflows/ci.yml"><img src="https://github.com/calebdw/mago-laravel/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/calebdw/mago-laravel" alt="License"></a>
</p>

[Mago](https://mago.carthage.software/) is a really fast PHP analyzer, but it doesn't know Laravel. Ask it about `$user->email` or `User::query()->recent()` and it shrugs. This extension teaches it.

```php
$user->email;                  // string|null, straight from your migration
$user->status;                 // App\Status, because you cast it
$user->emial;                  // caught!

User::query()->where('name', 'Caleb');  // Builder<App\Models\User>
User::query()->pluck('email');          // Collection<int, string|null>
Post::query()->recent()->first();       // App\Models\Post|null, through your own scope
```

You don't have to annotate your columns, and you don't need a database running.

It's built by the maintainer of [phpstan-laravel](https://github.com/calebdw/phpstan-laravel), and the two share their framework types.

> [!WARNING]
> This is still young. Models and queries are in good shape, but plenty of Laravel isn't covered yet. Have a look at [what works today](https://calebdw.github.io/mago-laravel/latest/about/status/) first.

## Getting started

```sh
composer require --dev calebdw/mago-laravel
```

Then point your `mago.toml` at the preset for your Laravel version:

```toml
extends = "vendor/calebdw/mago-laravel/presets/laravel-13.toml"

[source]
paths = ["app", "database", "routes"]
includes = ["vendor"]
```

And run `vendor/bin/mago analyze`. That's it.

The [documentation](https://calebdw.github.io/mago-laravel/) covers the rest.

## License

[MIT](LICENSE)
