# What works today

Here's where things stand, so you can decide if it's ready for you.

**Works:**

- Columns, casts, accessors and relations on your models
- `builder-of<Post>` and the other [types for your own PHPDocs](../guide/phpdoc-types.md),
  on methods and on functions
- Collections: `->filter()` and `->whereNotNull()` drop `null`, and `->values()->all()` is a list,
  also in a variable or deep inside an array
- Collections of exact values, where `collect(['draft', 'sent'])` is fine as a
  `Collection<int, string>`
- The HTTP client: `Http::get()` gives a response, `Http::async()->get()` a promise
- Computed properties of Livewire components
- Traits, where `$this` has what every class that uses the trait has
- Columns your own `Blueprint` macros add in a migration
- The query builder of your connection, such as the one from a package for common table expressions
- `app('auth')`, `App::make(Report::class)`, `$app->config` and whatever else you get from the
  container. Only `$app['auth']` is `mixed`, so use `$app->make('auth')` there
- Translations by their key, and aliases such as `\DB`
- Relations you add with `resolveRelationUsing()`
- Queries that start with `User::query()`, and `User::where()` too if you
  [turn it on](../reference/configuration.md#forwardmodelcalls)
- Scopes, soft deletes, and your own builders and collections
- Calls like `whereEmail()`, including whether that column exists
- The query inside `whereHas('posts', fn ($query) => ...)` and
  `with(['posts' => fn ($query) => ...])`, also when you write `Builder $query` and the model has
  its own builder, and in `withWhereHas()` and `whereHasMorph()`
- Methods that a global scope adds to the query in `extend()`, such as `searchable()` from Scout
- `pluck()`, `value()` and `config()`
- What you read from a model by name, like `$post->getKey()`, `$post->getOriginal('title')` and
  `$post->getRawOriginal('created_at')`, and `Post::query()->max('id')`
- What collections make of their items: `sum('price')`, `groupBy('status')`, `keyBy('id')`,
  `flatten()` and so on
- `data_get()` and `Arr`: `Arr::get($data, 'user.name')`, `Arr::get($totals, $key)`, `Arr::only()`, `Arr::pluck()`,
  `Arr::dot()`, `Arr::map()`
- Facades that hand back what your closure returns, such as `DB::transaction()` and `Cache::remember()`
- The closures you pass to joins, `whereExists()`, model events like `created()`,
  `$this->app->singleton()`, and `callAfterResolving()`
- Shortcuts like `$users->map->name` and `$users->each->delete()`
- Your own pivot classes, also under another name, such as `->as('subscription')`
- [Validated data](../guide/validation.md), from form requests,
  `$request->validate([...])`, also in an MCP tool, and `Validator::make()`
- `$request->title` after `$request->validate(['title' => 'required|string'])`
- `$this->argument()` and `$this->option()` in your commands
- Factories, including your own states and `hasPosts()`
- `auth()`, `Auth::user()` and `$request->user()`, from your `auth` config
- `$post->toArray()`, where dates are strings and enums are their values
- `$post->only(['id', 'title'])` with the type of each column, and `parent::toArray()` in the
  resource of a model
- API and Nova resources that read from the model they wrap, and closures
  in `whenLoaded()` and the like
- `$post->toResource()` and `$posts->toResourceCollection()`, by the resource your model has
- Calls with a name of your own in them, such as `redirect('/')->withError('No')` and
  `DB::table('users')->whereEmail($email)`
- What you check with `abort_if()`, `abort_unless()`, `throw_if()` and `throw_unless()`:
  after `abort_unless($user, 404)` there is a user
- Macros and mixins, including `$this` inside them
- `$payments->driver('stripe')` on your own managers, from what `createStripeDriver()` returns
- `now()`, `Date::parse()`, `$request->date()` and the dates of a model, which follow
  `Date::use(CarbonImmutable::class)`
- Relations without generics, such as `public function author(): BelongsTo`. We
  ask your model what it is to, just like `php artisan model:show` does
- Calls that Laravel passes along: contracts, managers, your own facades, and
  Faker's providers
- Typed collections, builders and relations throughout the framework
- `$this` inside `Artisan::command()`
- [Fixing what some rules report](../reference/rules.md#let-mago-fix-it), with
  `mago analyze --fix`
- [Rewriting old code](../reference/fixes.md) to what Laravel has for it these days, with
  `mago lint --fix`

**Not yet:**

- Finding views that nothing uses, as Mago doesn't read Blade files. The
  [other rules](../reference/rules.md) of phpstan-laravel are here

Missing something you need?
[Say so](https://github.com/calebdw/mago-laravel/issues). It helps to know what
to do next.

## Should I use this or phpstan-laravel?

[phpstan-laravel](https://phpstan-laravel.dev/) has been around longer and
understands a lot more of Laravel. If you want the most thorough checks you can
get today, use that one.

If you're already on Mago, or you care most about speed and can live with the
list above, use this one. Nothing stops you from running both:
Mago while you work, PHPStan in CI.

They have the same maintainer and share their framework types, so when those get
better, both do.
