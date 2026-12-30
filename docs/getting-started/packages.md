# Working on a package

A package doesn't have an application to boot, so you need something to stand in
for one. If you test your package with
[Testbench](https://packages.tools/testbench), you already have it. If not:

```bash
composer require --dev orchestra/testbench
```

The rest is the same as for an application, only with your package's folders:

```toml
extends = "vendor/calebdw/mago-laravel/presets/laravel-13.toml"

[source]
paths = ["src", "database"]
includes = ["vendor"]
```

There's nothing to switch on. When there's no `bootstrap/app.php`, the extension
reaches for Testbench. It also registers the service providers you've listed
under `extra.laravel.providers` in `composer.json`, just like an application
that installs your package would.

Keep your migrations somewhere other than `database/migrations`? Tell the
extension [where to look](../reference/configuration.md#migrationdirectories).
