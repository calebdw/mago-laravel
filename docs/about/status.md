# What is supported

The extension is young. This is where it stands.

| | |
| --- | --- |
| Framework types: collections, builders, relations | :material-check: |
| Columns from migrations and schema dumps | :material-check: |
| Casts, accessors and relation properties | :material-check: |
| Queries started on a model | :material-check: |
| Scopes, soft deletes and dynamic wheres | :material-check: |
| Custom builders and collections | :material-check: |
| `$this` in `Artisan::command()` closures | :material-check: |
| Macros and `resolveRelationUsing()` | Not yet |
| `pluck()`, `config()`, `validated()` and other results that depend on arguments | Not yet |
| Model factories | Not yet |
| Higher order proxies, such as `$users->map->name` | Not yet |
| Laravel specific rules | Not yet |

## Compared to phpstan-laravel

[phpstan-laravel](https://phpstan-laravel.dev/) is mature, and understands far
more of Laravel. Both have the same maintainer and share one set of framework
types, so an improvement to those reaches both.

Choose phpstan-laravel for the most complete analysis today. Choose this one if
you already use Mago, or want its speed and can live with the gaps above. You
can also run both.
