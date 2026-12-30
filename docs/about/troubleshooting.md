# Troubleshooting

## My app won't boot

The error tells you what your app threw, and where. A good first check is
whether `php artisan about` works from the folder your `mago.toml` is in, since
that's where the extension starts from. [Booting](../guide/booting.md) explains
what happens there.

## "Ambiguous method call to `where`"

You're calling `User::where()` without `query()`, and we only follow that when
[you ask us to](../guide/queries.md#what-about-userwhere).

## It doesn't know one of my columns

It's usually one of these:

- **The migration lives somewhere else.** Add the folder to
  [`migrationDirectories`](../reference/configuration.md#migrationdirectories).
- **It's in a schema dump,** and there's
  [no parser for it](../getting-started/installation.md#if-you-squash-your-migrations).
- **The migration is too clever.** We read migrations without running them, so a
  column that comes from a loop over some config, or from raw SQL, stays
  invisible.

If you can't work around it, add a `@property` tag to the model. That always
wins.

## My relations are all `mixed`

They need [that one line](../guide/model-properties.md#relations) saying what
they relate to: `/** @return HasMany<Post, $this> */`.

## Laravel's own classes are missing methods

Two things to check. Is your preset for the Laravel version you're actually on?
And did this package's `patches` folder end up in your `paths` or `includes`? It
shouldn't be in either.

## I think it's wrong

It might be! Put this in your code and run the analysis to see what Mago thinks:

```php
\Mago\inspect($user->email);
```

If that's not what you'd get at runtime, please
[open an issue](https://github.com/calebdw/mago-laravel/issues). Include the
model and the line, and we can usually take it from there.
