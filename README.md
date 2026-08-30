# Mago Laravel

A [Mago](https://mago.carthage.software/) extension for analyzing Laravel applications and packages.

## Current support

The initial analyzer plugin provides types for modern Eloquent accessor properties. A protected accessor such as:

```php
/** @return Attribute<string, int> */
protected function displayName(): Attribute
{
    return Attribute::make(
        get: fn (mixed $value): string => (string) $value,
        set: fn (int $value): int => $value,
    );
}
```

establishes `$model->display_name` with a `string` read type and an `int` write type. Read-only and write-only accessors declared with `never` are also supported.

## Installation

Install the package with Composer, then create a worker entrypoint in the consuming project:

```php
<?php

declare(strict_types=1);

use CalebDW\MagoLaravel\LaravelExtension;
use Mago\Sdk\Worker;

require dirname(__DIR__) . '/vendor/autoload.php';

(new Worker(LaravelExtension::create()))->run();
```

Configure the worker in `mago.toml`:

```toml
[extension-hosts.laravel]
command = ["php", ".mago/extensions.php"]
```

## Stubs

Laravel's `Attribute` class does not currently declare its getter and setter generic types. The plugin contributes a complete Mago initialization stub so `Attribute<TGet, TSet>` can drive property reads and writes.

PHPStan stub files are partial PHPDoc overlays, while Mago initialization stubs replace vendored declarations. They should not be shared byte-for-byte. A future standalone stub package can distribute separate, tested `phpstan/` and `mago/` representations if more metadata needs to be shared between analyzers.

## Roadmap

The next model-property layer is schema-derived columns and casts. That requires deterministic discovery and parsing of migrations or schema dumps, followed by Laravel cast-aware read and write type mapping. It is intentionally separate from accessor properties.
