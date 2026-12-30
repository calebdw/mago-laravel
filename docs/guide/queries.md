# Queries

## Starting from a model

A model passes calls it does not know to its query builder. Those calls have the
builder's own parameters and return types:

```php
User::where('name', 'Caleb')->first();   // App\Models\User|null
User::find(1);                           // App\Models\User|null
User::find([1, 2]);                      // Collection<int, App\Models\User>
User::count();                           // non-negative-int

User::where();                           // reported: too few arguments
User::missing();                         // reported
```

A method or relation of your own with the same name, such as `latest()`, takes
precedence, as it does in Laravel.

## Scopes

Both styles work on models, builders and relations. The first parameter is left
out, and the rest are checked:

```php
public function scopeTitled(Builder $query, string $title): void { /* ... */ }

#[Scope]
protected function recent(Builder $query, int $days = 7): void { /* ... */ }
```

```php
Post::titled('Mago');               // Builder<App\Models\Post>
$user->posts()->recent()->first();  // App\Models\Post|null

Post::recent('yesterday');          // reported
```

`withTrashed()`, `restore()` and the other soft delete methods are available
when the model uses `SoftDeletes`.

Dynamic wheres such as `whereEmail()` are accepted, but the column is **not**
checked.

## Custom builders

`#[UseEloquentBuilder]`, `$builder` and `newEloquentBuilder()` are all
recognized. Give the builder a template, so it knows its model:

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
Article::popular(5);           // App\Models\PostBuilder<App\Models\Article>
Article::popular(5)->first();  // App\Models\Article|null
```

## Custom collections

`#[CollectedBy]`, `$collectionClass` and `newCollection()` are recognized
wherever a query or relation returns a collection:

```php
Post::all();             // App\Models\PostCollection<int, App\Models\Post>
$user->posts()->get();   // App\Models\PostCollection<int, App\Models\Post>
```
