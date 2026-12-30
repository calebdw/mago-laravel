# Configuration

The preset is enough for most applications. To change how the extension finds
things, create your own worker.

## Custom worker

```php title=".mago/worker.php"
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

```toml title="mago.toml"
extends = "vendor/calebdw/mago-laravel/presets/laravel-13.toml"

[extension-hosts.laravel]
command = ["php", ".mago/worker.php"]
```

A worker accepts several extensions, so this is also how to run others in the
same process.

## Options

### `basePath`

`string|null`, default: the working directory.

The root of your application.

### `bootstrapFile`

`string|null`, default: `bootstrap/app.php`.

A file that returns the application. Without it, and with Testbench installed,
[a package application](../getting-started/packages.md) is created.

### `migrationDirectories`

`list<string>`, default: `['database/migrations']`.

Where to read migrations, relative to `basePath`. Globs are expanded. Setting
this replaces the default, so list `database/migrations` too if you use it.

### `schemaDirectories`

`list<string>`, default: `['database/schema']`.

Where to read squashed schema dumps. Works like `migrationDirectories`.

### `sqlParser`

`string`, default: `SqlParserManager::DRIVER_AUTO`.

Which [parser](../getting-started/installation.md#squashed-schema-dumps) reads
schema dumps. One of the `DRIVER_*` constants of
`CalebDW\MagoLaravel\Schema\Sql\SqlParserManager`:

| Constant | Parser |
| --- | --- |
| `DRIVER_AUTO` | The first one installed, in the order below |
| `DRIVER_PHPMYADMIN` | `phpmyadmin/sql-parser` |
| `DRIVER_IAMCAL` | `iamcal/sql-parser` |
| `DRIVER_POSTGRES` | `calebdw/pg-schema-parser` |

## Worker processes

Mago decides how many workers to start. Each one boots your application, so if
memory is tight, or booting is slow, set a number:

```toml
[extension-hosts.laravel]
workers = 2
```

Mago's own documentation lists [every host option][hosts].

[hosts]: https://mago.carthage.software/latest/en/extensions/configuration/
