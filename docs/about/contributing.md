# Contributing

```bash
composer install
just check
```

`just check` runs the formatter, linter, analyzer and all tests. Without
[just](https://just.systems/), the commands are in the `Justfile`.

## Tests

`tests/corpus` is a small Laravel application, analyzed by the real Mago binary.
`Mago\confirm()` asserts an inferred type, and `@mago-expect` an error:

```php
\Mago\confirm(User::find(1), 'App\Models\User|null');

// @mago-expect analysis:too-few-arguments
User::where();
```

Any change to what the extension infers should come with a line there.

## How types get to Mago

From cheapest to most expensive, so prefer the first that works:

1. **Patches** in `patches/` refine Laravel's own PHPDoc. Mago reads them
   natively, so they cost nothing at runtime.
2. **Stubs** in `stubs/` describe the queries a model forwards. The extension
   adds them when the analysis starts.
3. **Providers** in `src/Analyzer/Providers` answer questions about your
   application while it is analyzed.

## Generated files

`patches/` and `stubs/` are generated from the stubs of phpstan-laravel. Fix
types there, then run this for each supported Laravel version:

```bash
just sync-patches ../phpstan-laravel/stubs <oldest>/vendor/autoload.php
just sync-queries <newest>/vendor/autoload.php
```

`<oldest>` and `<newest>` are projects with the oldest and newest supported
release of that version. Mago rejects a patch for a method the installed release
does not have, so patches must come from the oldest.

## Documentation

```bash
just docs
```
