# Booting your application

Much of Laravel is only decided at runtime: which casts a model has, which
builder and collection it uses, which table it reads. So each Mago worker boots
your application once, and then asks real model instances.

## What runs

The same sequence `php artisan` performs before a command: every service
provider's `register()` and `boot()`, including those of your dependencies.
**Whatever your providers do on boot, they do on every analysis.**

Models are created with `new`, and their casts and `newCollection()` are read.
Their classes are autoloaded, so code outside a class in those files runs too.

## What does not

- No migration is run. Migrations and schema dumps are parsed as text.
- No query is sent by the extension, and no database is needed.
- No route is handled, and no controller is created.

## When it cannot boot

The analysis stops and shows the exception:

```text
Unable to boot the Laravel application in `/srv/app`: ...
```

This is deliberate. Carrying on would report hundreds of errors that have
nothing to do with your code.

## A separate environment

If booting needs different settings, give the worker its own variables:

```toml
[extension-hosts.laravel]
environment = { APP_ENV = "testing" }
```

In a provider, `$this->app->environment('testing')` can then skip work the
analysis does not need.
