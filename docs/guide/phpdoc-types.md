# Types for your PHPDocs

Say you have a helper that returns the query of a model. Should it say `Builder<Post>`, or `PostBuilder`?
You don't have to keep track of that. Ask for the builder *of* the model, and you get the right one:

```php
/** @return builder-of<Post> */
public function published(): Builder
{
    return Post::query()->where('published', true);
}
```

These are the types you can use:

| Type | What it is |
| --- | --- |
| `builder-of<Post>` | The query builder of the model, your own one included |
| `builder-of<User, 'posts'>` | The builder of the model behind a relation |
| `collection-of<Post>` | The collection of the model. `collection-of<string, Post>` sets the key as well |
| `factory-of<Post>` | The factory of the model |
| `relation-of<User, 'posts'>` | The relation itself, such as `HasMany<Post, User>` |
| `eager-load-of<User, TRelations>` | What you can give to `with()` |
| `model-property<Post>` | A `string` that names a property of the model |
| `view-string` | A `string` that names a view |

They work with `static`, with templates, and for the parameters of a closure:

```php
/** @param Closure(builder-of<static>): mixed $query */
public static function pick(Closure $query): static
```

!!! note

    `model-property` and `view-string` are plain strings for now. The name isn't checked yet.

The types work on your own methods and functions, and with a `@template` that the arguments fill in:

```php
/**
 * @template T of Model
 * @param class-string<T> $model
 * @return collection-of<T>
 */
function allOf(string $model): Collection
{
    return $model::query()->get();
}

allOf(Post::class); // PostCollection<int, Post>
```

They count where you call the method or function. Inside of it, Mago doesn't know what such a parameter is yet, so it
isn't checked there.

They are the same types that [phpstan-laravel](https://github.com/calebdw/phpstan-laravel) has, so one PHPDoc is
enough if you use both tools.

## Traits

Mago checks a trait on its own, without the classes that use it. We look at those classes too, so a trait for your
models can call `$this->hasMany()`.

Mago still doesn't know what such a call returns. If you want that as well, tell it which class the trait is for:

```php
/** @require-extends Model */
trait HasComments
```
