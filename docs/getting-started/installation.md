# Installation

You'll need PHP 8.3 or newer, and Laravel 12.67+ or 13.38+.

## Install it

```bash
composer require --dev calebdw/mago-laravel
```

Don't have Mago yet? This brings it along (version 1.74 or newer).

## Point Mago at it

Each Laravel version has a preset. Extend the one you're on in your `mago.toml`:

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

Keep `vendor` in `includes`. That's how Mago finds Laravel itself, and without
it there's nothing for the extension to improve on.

## Run it

```bash
vendor/bin/mago analyze
```

If something looks off, ask Mago whether it can start the extension at all:

```bash
vendor/bin/mago extension validate
```

Still stuck? [Troubleshooting](../about/troubleshooting.md) covers the usual
suspects.

## If you squash your migrations

Migrations work out of the box. But if you've run `schema:dump` and have SQL
files in `database/schema`, the extension needs a parser to read them. Pick the
one for your database:

```bash
# MySQL and MariaDB
composer require --dev iamcal/sql-parser

# PostgreSQL
composer require --dev calebdw/pg-schema-parser
```

`phpmyadmin/sql-parser` works for MySQL too, and is used first if you have both.
It isn't installed for you because it's GPL licensed, and that should be your
call.
