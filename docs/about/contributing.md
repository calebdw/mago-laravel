# Contributing

Glad you're here! Getting set up is quick:

```bash
composer install
just check
```

That second command runs everything CI does. Don't have
[just](https://just.systems/)? Open the `Justfile` and run the commands
yourself, there's nothing magic in there.

## Adding a test

There's a small Laravel app in `tests/corpus`, and the tests are simply Mago
analyzing it. To say what a type should be, use `Mago\confirm()`. To say that a
line should fail, use `@mago-expect`:

```php
\Mago\confirm(User::find(1), 'App\Models\User|null');

// @mago-expect analysis:too-few-arguments
User::where();
```

If you change what the extension understands, add a line there to show it.

## Where does my change go?

There are three ways to teach Mago something. Try them in this order, because
the first ones cost nothing while the analysis runs:

1. **`patches/`** corrects the types on Laravel's own classes.
2. **`stubs/`** lists the query methods you can call on a model.
3. **`src/Analyzer/Providers`** is for everything that depends on the app being
   analyzed, like its columns or its config.

## Changing a framework type

Don't edit `patches/` or `stubs/` by hand, as they're generated. Fix the type in
the phpstan-laravel stubs, so both projects benefit, and then regenerate:

```bash
just sync-patches ../phpstan-laravel/stubs <oldest>/vendor/autoload.php
just sync-queries <newest>/vendor/autoload.php
```

Here `<oldest>` and `<newest>` are projects on the oldest and newest Laravel
release we support. Do this once for each major version.

Why the oldest for patches? Because Mago complains when a patch mentions a
method that doesn't exist yet in the version you have installed.

## Working on these docs

```bash
just docs
```
