# mago-laravel

<p>
  <a href="https://github.com/calebdw/mago-laravel/actions/workflows/ci.yml"><img src="https://github.com/calebdw/mago-laravel/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/calebdw/mago-laravel" alt="License"></a>
</p>

Teaches [Mago](https://mago.carthage.software/) about [Laravel](https://laravel.com)'s magic, from the maintainer of [phpstan-laravel](https://github.com/calebdw/phpstan-laravel).

```php
$user->email;                  // string|null, from the migration
$user->status;                 // App\Status, from the cast
$user->emial;                  // reported

User::where('name', 'Caleb');  // Builder<App\Models\User>
User::find([1, 2]);            // Collection<int, App\Models\User>
Post::recent()->first();       // App\Models\Post|null, through a scope
```

None of it needs annotations in your code, or a database.

> [!WARNING]
> Early development. See [what is supported](https://calebdw.github.io/mago-laravel/latest/about/status/) before relying on it.

## Installation

```sh
composer require --dev calebdw/mago-laravel
```

Extend the preset for your Laravel version in `mago.toml`:

```toml
extends = "vendor/calebdw/mago-laravel/presets/laravel-13.toml"

[source]
paths = ["app", "database", "routes"]
includes = ["vendor"]
```

## Documentation

Everything else is in the [documentation](https://calebdw.github.io/mago-laravel/).

## Acknowledgments

The schema parsing and the framework types come from phpstan-laravel, and so in part from [Larastan](https://github.com/larastan/larastan) by Can Vural and Nuno Maduro.

## License

[MIT](LICENSE)
