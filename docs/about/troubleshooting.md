# Troubleshooting

## The application cannot boot

The error includes the exception your application threw, and where. Mago runs
workers from the directory of `mago.toml`, so check that `php artisan about`
works there. See [booting](../guide/booting.md).

## A column is unknown

Check that:

- its migration is in `database/migrations`, or in a
  [configured directory](../reference/configuration.md#migrationdirectories)
- a schema dump has [a parser](../getting-started/installation.md#squashed-schema-dumps)
- the migration does not decide on columns at runtime, as it is only read

A `@property` tag on the model settles anything the migrations cannot say.

## Everything on a relation is `mixed`

Add the generic types: `/** @return HasMany<Post, $this> */`.

## Framework classes are reported as missing methods

Use the preset that matches your Laravel version. Do not add the package's
`patches` directory to `includes`, or to `paths`.

## See what the extension does

```bash
MAGO_LOG=debug vendor/bin/mago analyze
```

`Mago\inspect($expression)` in your code prints the type Mago sees. When it is
wrong, please [open an issue](https://github.com/calebdw/mago-laravel/issues)
with the model and the line.
