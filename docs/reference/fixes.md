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
| `anonymous-migration` (have a look) | `class CreatePosts extends Migration {}` | `return new class extends Migration {};` |
| `default-authorize` (have a look) | `public function authorize() { return true; }` | gone |
| `environment-check` | `app()->environment() === 'local'` | `app()->environment('local')` |
| `facade-alias` (have a look) | `use DB;` | `use Illuminate\Support\Facades\DB;` |
| `facade-alias` (have a look) | `\DB::table('posts')` | `DB::table('posts')`, and the import |
| `filled-blank` | `! blank($name)` | `filled($name)` |
| `filled-blank` | `! filled($name)` | `blank($name)` |
| `nullsafe-optional` (have a look) | `optional($user)->name` | `$user?->name` |
| `permanent-redirect` | `Route::redirect('/a', '/b', 301)` | `Route::permanentRedirect('/a', '/b')` |
| `queueable-trait` | `use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;` | `use Queueable;` |
| `redirect-helper` | `redirect()->back()` | `back()` |
| `redirect-helper` | `redirect()->route('home')` | `to_route('home')` |
| `report-if` | `if ($x) { report('Oops'); }` | `report_if($x, 'Oops');` |
| `relation-type` | `posts(): HasMany` | `/** @return HasMany<Post, $this> */` above it |
| `resolve` | `app(Mailer::class)` | `resolve(Mailer::class)` |
| `scope-type` | `scopePopular(Builder $query)` | `/** @param Builder<$this> $query */` above it |
| `today` | `now()->startOfDay()` | `today()` |
| `validation-rule-list` | `'required\|string'` | `['required', 'string']` |

### `abort-if` and `report-if`

PHP works out the arguments of `abort_if()` even when there's nothing wrong. So
this only touches plain values, like `404` or `'Not found'`. An
`abort(404, $this->explain())` stays in its `if`.

### `anonymous-migration`

If a test or another migration asks for the class by its name, that stops working.
So search for the name before you accept the change.

### `default-authorize`

A form request without `authorize()` lets everyone in, which is just what
`return true` does. It stays if there's more to it, like a comment that says why.

### `facade-alias`

It knows the aliases that come with Laravel. Did you give one of them to a class
of your own? Then don't use this one.

If the name is already taken in a file, you get the full name instead of an
import.

### `nullsafe-optional`

For null and for objects, these do the same. But `optional()` also keeps quiet
about a string or an array, and about a property that isn't there. If some of
your code counts on that, `?->` will complain about it.

### `queueable-trait`

Laravel has a trait that combines the other four, and it's called `Queueable` too.
The one you get is `Illuminate\Foundation\Queue\Queueable`. Imports that are no
longer needed go away with it.

### `relation-type`

This one pays off right away: once Mago knows which model is on the other side, it
knows what you get from `$user->posts`, and what you can call on it.

What you wrote in a docblock stays, and a plain `@return HasMany` gets its models. It
only looks at methods that do nothing but return the relation, and it needs to see
the class there, as in `$this->hasMany(Post::class)`.

### `scope-type`

The same for scopes, whether they start with `scope` or have the `#[Scope]`
attribute. For the factory of a model there's
[a rule](rules.md#missing-factory-type) of its own.

### `validation-rule-list`

This is for the rules you pass to `validate()`, `validator()` and
`Validator::make()`. For `$request->validate()` and `$this->validate()` it goes by
the name of the variable, so those need `--potentially-unsafe`.

For the `rules()` method of a form request, Mago already has
`prefer-array-validation-rules`. They go well together.

## Looking for more?

The [rules for `mago analyze`](rules.md#let-mago-fix-it) have a few fixes of their
own. Mago also comes with [rules for Laravel][mago], once you add
`integrations = ["laravel"]` under `[linter]`.

And if you want a whole codebase brought up to date, [Rector][rector] does much
more than this.

[mago]: https://mago.carthage.software/latest/en/tools/linter/rules/
[rector]: https://github.com/driftingly/rector-laravel
