# Queries

`User::where()` isn't a real method. Neither is `User::find()`. Your model
quietly passes them on to a query builder, which is lovely to write and
impossible to follow for an analyzer. Here's what you get with the extension.

## Starting from a model

```php
User::where('name', 'Caleb')->first();  // App\Models\User|null
User::find(1);                          // App\Models\User|null
User::find([1, 2]);                     // Collection<int, App\Models\User>
User::count();                          // non-negative-int
```

The arguments are checked too:

```php
User::where();     // caught: where() needs a column
User::wehre('a');  // caught: no such method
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

Use them from the model, from a query, or from a relation:

```php
Post::titled('Hello');              // Builder<App\Models\Post>
$user->posts()->recent()->first();  // App\Models\Post|null

Post::recent('yesterday');          // caught: $days is an int
```

Soft deletes come along for free. If your model uses the trait, `withTrashed()`
and friends are there. If it doesn't, you'll hear about it.

!!! note

    Shortcuts like `whereEmail('...')` are accepted, but we don't check yet that
    there's an `email` column. A typo there will slip through.

## Querying relations

Inside the closure you get a query for the related model, so its scopes and
builder methods are all there:

```php
User::whereHas('posts', fn ($query) => $query->recent());
User::whereHas('posts.comments', fn ($query) => $query->approved());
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
User::pluck('email');                     // Collection<int, string|null>
User::pluck('status', 'name');            // Collection<string, App\Status>
User::where('id', 1)->value('email');     // string|null

Post::all()->pluck('user.name');          // Collection<int, string|null>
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
Post::popular(5);           // PostBuilder<App\Models\Post>
Post::popular(5)->first();  // App\Models\Post|null
```

## Your own collections

Same story. Use `#[CollectedBy]`, `$collectionClass` or `newCollection()`, and
you'll get your collection back everywhere Laravel hands you one:

```php
Post::all();            // PostCollection<int, App\Models\Post>
$user->posts()->get();  // PostCollection<int, App\Models\Post>
```
