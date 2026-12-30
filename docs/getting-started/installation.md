# Installation

## Requirements

| | Supported |
| --- | --- |
| PHP | 8.3+ |
| Laravel | 12.67+ and 13.38+ |
| Mago | 1.74+ |

## Install the package

```bash
composer require --dev calebdw/mago-laravel
```

This installs Mago as well, if your project does not have it yet.

## Extend the preset

Extend the preset for your Laravel version in `mago.toml`:

=== "Laravel 13"

    ```toml
    extends = "vendor/calebdw/mago-laravel/presets/laravel-13.toml"

    [source]
    paths = ["app", "database", "routes"]
    includes = ["vendor"]
    ```

=== "Laravel 12"

    ```toml
    extends = "vendor/calebdw/mago-laravel/presets/laravel-12.toml"

    [source]
    paths = ["app", "database", "routes"]
    includes = ["vendor"]
    ```

`includes` must contain `vendor`, as the framework's types refine the classes
Mago finds there.

Then analyze as usual:

```bash
vendor/bin/mago analyze
```

## Check that it works

```bash
vendor/bin/mago extension validate
```

This starts the extension and lists what it registers, without analyzing your
code. If it fails, see [troubleshooting](../about/troubleshooting.md).

## Squashed schema dumps

If you have dumps in `database/schema`, reading them needs an SQL parser. None
is installed for you:

```bash
composer require --dev iamcal/sql-parser          # MySQL, MIT
composer require --dev phpmyadmin/sql-parser      # MySQL, GPL-2.0-or-later
composer require --dev calebdw/pg-schema-parser   # PostgreSQL, MIT
```

`phpmyadmin/sql-parser` is preferred when both MySQL parsers are installed.
