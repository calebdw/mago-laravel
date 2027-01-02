# Fixes

Laravel keeps getting shorter ways to say things, and old code doesn't learn them
by itself. These rules find the long way around, and Mago rewrites it for you.

They're all off until you turn them on.

## Turning them on

These are linter rules, so they live in your `mago.toml`. Mind the quotes, as
there's a slash in the name:

```toml title="mago.toml"
[linter.rules]
"laravel/laravel-abort-if" = { enabled = true }
"laravel/laravel-today" = { enabled = true, level = "error" }
"laravel/laravel-resolve" = { enabled = true, exclude = ["tests/"] }
```

Or try one without changing your config at all:

```shell
vendor/bin/mago lint --only laravel/laravel-abort-if
```

Separate them with a comma to run a few at once.

## Fixing your code

Have a look at what would change, and then let Mago do it:

```shell
vendor/bin/mago lint --only laravel/laravel-abort-if --fix --dry-run
vendor/bin/mago lint --only laravel/laravel-abort-if --fix
```

Leave out `--only` to fix everything you turned on, Mago's own rules included.
Add `--format-after-fix` if Mago formats your code as well.

Going through an older app? Do one rule at a time and commit in between. That
makes for diffs you can actually read.

Some fixes are right nearly always, but can't be sure. Those are marked with
"have a look" below, and Mago leaves them alone unless you add
`--potentially-unsafe`.

A few things stay as they are on purpose. If a comment would get lost, or if
it's not entirely clear what the code does, you won't hear about it.

## The rules

These are short names. Put `laravel/laravel-` in front of them.

| Rule | Before | After |
| --- | --- | --- |
| `abort-if` | `if ($x) { abort(404); }` | `abort_if($x, 404);` |
| `abort-if` | `if (! $x) { abort(404); }` | `abort_unless($x, 404);` |
| `filled-blank` | `! blank($name)` | `filled($name)` |
| `filled-blank` | `! filled($name)` | `blank($name)` |
| `permanent-redirect` | `Route::redirect('/a', '/b', 301)` | `Route::permanentRedirect('/a', '/b')` |
| `redirect-helper` | `redirect()->back()` | `back()` |
| `redirect-helper` | `redirect()->route('home')` | `to_route('home')` |
| `report-if` | `if ($x) { report('Oops'); }` | `report_if($x, 'Oops');` |
| `resolve` | `app(Mailer::class)` | `resolve(Mailer::class)` |
| `today` | `now()->startOfDay()` | `today()` |

### `abort-if` and `report-if`

PHP works out the arguments of `abort_if()` even when there's nothing wrong. So
this only touches plain values, like `404` or `'Not found'`. An
`abort(404, $this->explain())` stays in its `if`.

## Looking for more?

The [rules for `mago analyze`](rules.md#let-mago-fix-it) have a few fixes of their
own. Mago also comes with [rules for Laravel][mago], once you add
`integrations = ["laravel"]` under `[linter]`.

And if you want a whole codebase brought up to date, [Rector][rector] does much
more than this.

[mago]: https://mago.carthage.software/latest/en/tools/linter/rules/
[rector]: https://github.com/driftingly/rector-laravel
