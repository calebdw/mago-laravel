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
\Mago\confirm(User::query()->find(1), 'App\Models\User|null');

// @mago-expect analysis:too-few-arguments
User::query()->where();
```

If you change what the extension understands, add a line there to show it.

## Where does my change go?

There are two places to teach Mago something. Try the first one first, because it
costs nothing while the analysis runs:

1. **`patches/`** corrects the types on Laravel's own classes.
2. **`src/Analyzer/Providers`** is for everything that depends on the app being
   analyzed, like its columns or its config.

Coming from PHPStan? What PHPStan calls a stub, Mago calls a patch. The one
difference is that a patch can't add anything, only correct what's already there.

You won't find the query methods of a model anywhere, like `where()` in
`User::where()`. When `forwardModelCalls` is on, we read them from the query
builder of whichever Laravel is installed. A new method in Laravel works right
away.

## Changing a framework type

Don't edit `patches/` by hand, as it's generated. Fix the type in the
phpstan-laravel stubs, so both projects benefit, and then regenerate:

```bash
just sync-patches ../phpstan-laravel/stubs <oldest>/vendor/autoload.php
```

Here `<oldest>` is a project on the oldest Laravel release we support. Do this
once for each major version.

Why the oldest? Because Mago complains when a patch mentions a method that
doesn't exist yet in the version you have installed.

## Working on these docs

```bash
just docs
```
