# Configuration

Most people never need this page. The preset looks in the places Laravel puts
things, and that's that.

If your project is laid out differently, write your own version of the small
script that starts the extension, and pass it some options.

## Using your own script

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

Running other Mago extensions? You can start those from the same script.

## Options

### `migrationDirectories`

Where your migrations are. It's `database/migrations` unless you say otherwise.

You can use wildcards, which is handy if your app is split into modules. Note
that your list *replaces* the default, so put `database/migrations` in there too
if you still use it.

### `schemaDirectories`

Where your squashed schema dumps are. It's `database/schema` by default, and
works the same way.

### `forwardModelCalls`

Set it to `true` if you write `User::where()` rather than
`User::query()->where()`. It's off by default, because following those calls
makes every run a bit slower. [Here's the longer story][forwarding].

### `rules`

Extra checks you can turn on, all of them off by default:

```php
use CalebDW\MagoLaravel\Rule;

LaravelExtension::create(
    forwardModelCalls: true,
    rules: [Rule::ModelForwardingToBuilder],
);
```

[See what there is](rules.md).

### `sqlParser`

Which parser reads those dumps. By default it uses whichever one you have
installed, so you'd only set this to settle a tie. The options are constants on
`CalebDW\MagoLaravel\Schema\Sql\SqlParserManager`:

| Constant | Parser |
| --- | --- |
| `DRIVER_AUTO` | The first one installed, in the order below |
| `DRIVER_PHPMYADMIN` | `phpmyadmin/sql-parser` |
| `DRIVER_IAMCAL` | `iamcal/sql-parser` |
| `DRIVER_POSTGRES` | `calebdw/pg-schema-parser` |

### `basePath`

The root of your application. Normally that's wherever `mago.toml` is.

### `bootstrapFile`

The file that returns your application, if it isn't `bootstrap/app.php`.

## If it uses too much memory

Mago starts several copies of the extension to go faster, and each one boots
your app. For a big app on a small CI machine, that adds up. You can put a cap
on it:

```toml
[extension-hosts.laravel]
workers = 2
```

Mago has [a few more settings like this][hosts].

[forwarding]: ../guide/queries.md#what-about-userwhere
[hosts]: https://mago.carthage.software/latest/en/extensions/configuration/
