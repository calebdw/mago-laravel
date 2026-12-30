# Queries

Start a query from a model, and Mago follows it all the way to the result.

## Starting from a model

```php
User::query()->where('name', 'Caleb')->first();  // App\Models\User|null
User::query()->find(1);                          // App\Models\User|null
User::query()->find([1, 2]);                     // Collection<int, App\Models\User>
User::with('posts')->get();                      // Collection<int, App\Models\User>
```

The arguments are checked too:

```php
User::query()->where();     // caught: where() needs a column
User::query()->wehre('a');  // caught: no such method
```

## What about `User::where()`?

`query()`, `with()` and `all()` are real methods on your model. `where()` isn't,
and neither is `find()`. Your model quietly passes those on to a new query.

We don't follow that unless you ask, because it makes every run a little slower
and plenty of people prefer `User::query()->where()` anyway. Until you do, Mago
reports an *ambiguous method call*.

If your app is full of `User::where()`, that's fine. Turn on
[`forwardModelCalls`](../reference/configuration.md#forwardmodelcalls) and it
works the same as the examples above:

```php
User::where('name', 'Caleb')->first();  // App\Models\User|null
Post::recent()->get();                  // Collection<int, App\Models\Post>
```

What if your model has its own `latest()` relation, or its own `find()`? Then
yours is used, exactly as Laravel would.

## Scopes

Old style or new style, both work:

```php
public function scopeTitled(Builder $query, string $title): void
{
    $query->where('title', $title);
}

#[Scope]
protected function recent(Builder $query, int $days = 7): void
{
    $query->where('created_at', '>', now()->subDays($days));
}
```

Use them from a query or from a relation:

```php
Post::query()->titled('Hello');              // Builder<App\Models\Post>
$user->posts()->recent()->first();           // App\Models\Post|null

Post::query()->recent('yesterday');          // caught: $days is an int
```

Soft deletes come along for free. If your model uses the trait, `withTrashed()`
and friends are there. If it doesn't, you'll hear about it.

Shortcuts like `whereEmail()` are checked against your table:

```php
User::query()->whereEmail('caleb@example.com');
User::query()->whereNameOrEmail('Caleb', 'caleb@example.com');
User::query()->whereEmial('caleb@example.com');  // caught: no such column
```

If we can't find the table, or the relation joins another one, any name goes.

## Querying relations

Inside the closure you get a query for the related model, so its scopes and
builder methods are all there:

```php
User::query()->whereHas('posts', fn ($query) => $query->recent());
User::query()->whereHas('posts.comments', fn ($query) => $query->approved());
```

`whereHasMorph()` works too, with a query for the models you list.

So do the closures you use while eager loading and counting:

```php
$user->load(['posts' => fn ($query) => $query->recent()]);      // HasMany<Post, User>
User::with(['posts.comments' => fn ($query) => $query->approved()]);
User::query()->withCount(['posts' => fn ($query) => $query->recent()]);  // Builder<Post>
```

This needs the relation's name written out. If it's in a variable, we can't tell
which model you mean.

## Finding by an id we know nothing about

`find()` gives you one model for one id, and a collection for a list of them. If
the id is `mixed`, we assume it's a single one. That's nearly always right, and
the alternative is a pile of errors about collections you never asked for.

## Plucking

`pluck()` and `value()` know your columns, casts and accessors:

```php
User::query()->pluck('email');                     // Collection<int, string|null>
User::query()->pluck('status', 'name');            // Collection<string, App\Status>
User::query()->where('id', 1)->value('email');     // string|null

Post::all()->pluck('user.name');                   // Collection<int, string|null>
```

Pass a column we don't know, or a variable we can't see into, and you're back to
`mixed`.

## Your own builders

However you hook up a custom builder, whether with `#[UseEloquentBuilder]`, the
`$builder` property or `newEloquentBuilder()`, it's picked up. Just let the
builder know which model it's for, using a template:

```php
/**
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class PostBuilder extends Builder
{
    /** @return $this */
    public function popular(int $likes): static
    {
        return $this->where('likes', '>', $likes);
    }
}
```

```php
Post::query()->popular(5);           // PostBuilder<App\Models\Post>
Post::query()->popular(5)->first();  // App\Models\Post|null
```

## Your own collections

Same story. Use `#[CollectedBy]`, `$collectionClass` or `newCollection()`, and
you'll get your collection back everywhere Laravel hands you one:

```php
Post::all();            // PostCollection<int, App\Models\Post>
$user->posts()->get();  // PostCollection<int, App\Models\Post>
```

## Shortcuts on collections

Laravel's `map->name` style works for properties and methods:

```php
$users->map->email;                 // Collection<int, string|null>
$users->each->delete();             // Collection<int, App\Models\User>
$users->reject->is_admin->first();  // App\Models\User|null
$users->flatMap->posts;             // Collection<array-key, App\Models\Post>
```
