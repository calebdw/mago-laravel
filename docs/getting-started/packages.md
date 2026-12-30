# Analyzing a package

A package has no application to boot, so [Testbench](https://packages.tools/testbench)
supplies one:

```bash
composer require --dev orchestra/testbench calebdw/mago-laravel
```

```toml
extends = "vendor/calebdw/mago-laravel/presets/laravel-13.toml"

[source]
paths = ["src", "database"]
includes = ["vendor"]
```

Testbench is used whenever there is no `bootstrap/app.php`. Service providers
listed under `extra.laravel.providers` in your `composer.json` are registered as
they would be in an application.

Migrations are read from `database/migrations`. If yours live elsewhere, set
[`migrationDirectories`](../reference/configuration.md#migrationdirectories).
