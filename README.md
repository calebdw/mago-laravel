# Mago Laravel

A [Mago](https://mago.carthage.software/) extension for analyzing Laravel applications and packages, from the maintainer of [phpstan-laravel](https://github.com/calebdw/phpstan-laravel).

> [!WARNING]
> Early development. See [what is missing](#not-supported-yet) before relying on it.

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

Laravel 12.67+ and 13.38+ are supported, on PHP 8.3 or newer.

## What it understands

- **Framework types.** Generics and precise signatures for collections, builders, relations and more, as Mago patches generated from the phpstan-laravel stubs.
- **Columns**, read from migrations and squashed schema dumps.
- **Casts**, including enums, `Castable` classes and custom casts, with separate read and write types.
- **Accessors**, both `Attribute` and `getFooAttribute()`.
- **Relation properties**, including custom collections and `*_count`.
- **Queries started on a model**, such as `User::where()` and `User::find()`, with the builder's own signatures.
- **Scopes**, both `scopeActive()` and `#[Scope]`, plus soft deletes and dynamic wheres, on models, builders and relations.
- **Custom builders and collections**, however the model declares them.

`@property` tags always win over inferred types.

## Not supported yet

- Macros and `resolveRelationUsing()`.
- Argument dependent return types, such as `pluck()`, `config()` and `validated()`.
- The phpstan-laravel rules.

## How it works

Each Mago worker boots your application once, from `bootstrap/app.php` or [Testbench](https://packages.tools/testbench) for packages, and answers questions about it. The analysis stops with an error when the application cannot boot.

Migrations are parsed and never run. Reading schema dumps needs one of `phpmyadmin/sql-parser`, `iamcal/sql-parser` or `calebdw/pg-schema-parser`.

## Configuration

To change the defaults, or to share the worker with other extensions, create your own worker:

```php
<?php

declare(strict_types=1);

use CalebDW\MagoLaravel\LaravelExtension;
use Mago\Sdk\Worker;

require dirname(__DIR__) . '/vendor/autoload.php';

(new Worker(
    LaravelExtension::create(
        migrationDirectories: ['database/migrations', 'modules/*/migrations'],
    ),
))->run();
```

```toml
[extension-hosts.laravel]
command = ["php", ".mago/worker.php"]
```

## Development

`just check` runs everything. `tests/corpus` is a small application analyzed by the real Mago binary, where `Mago\confirm()` asserts inferred types.

`patches/` and `stubs/` are generated, so fix types in the phpstan-laravel stubs and run this for each supported Laravel version:

```sh
just sync-patches ../phpstan-laravel/stubs <oldest>/vendor/autoload.php
just sync-queries <newest>/vendor/autoload.php
```

Patches come from the oldest supported release of a major version, as Mago rejects a patch for a method the installed release does not have yet. The queries a model forwards have no such limit and come from the newest.
