# Model properties

You've never declared `$user->email` anywhere, yet it works. Laravel looks it up
when you ask for it. The extension does the same detective work ahead of time,
so Mago knows what you'll get.

And if you've written a `@property` tag, that wins. You know your code best.

## Columns

These come from your migrations. Say you have this one:

```php
Schema::create('users', function (Blueprint $table) {
    $table->id();
    $table->string('email')->nullable();
    $table->enum('role', ['admin', 'member']);
    $table->timestamps();
});
```

Then Mago knows all of this:

```php
$user->id;          // non-negative-int
$user->email;       // string|null
$user->role;        // 'admin'|'member'
$user->created_at;  // Illuminate\Support\Carbon|null

$user->email = 42;  // caught: that's not a string
```

Later migrations count as well. Drop a column, and using it becomes an error.

## Casts

If you cast a column, you get the type you cast it to. It doesn't matter whether
you use the `$casts` property or the `casts()` method:

```php
protected function casts(): array
{
    return [
        'seen_at' => 'immutable_datetime',
        'status' => Status::class,
    ];
}
```

```php
$user->status;                  // App\Status
$user->seen_at;                 // Carbon\CarbonImmutable|null
$user->seen_at = '2026-01-01';  // fine, Laravel converts it for you
```

Notice that last line. What you can put in isn't always what you get out, and
the extension keeps track of both.

Writing your own cast? Say what goes in and what comes out, and it'll work the
same way:

```php
/** @implements CastsAttributes<Money, Money|int> */
final class MoneyCast implements CastsAttributes
```

## Accessors

Same idea here. The first type is what you read, the second is what you write.
If there's no setter, make it `never`:

```php
/** @return Attribute<string, never> */
protected function initials(): Attribute
{
    return Attribute::get(fn () => Str::initials($this->name));
}
```

```php
$user->initials;         // string
$user->initials = 'CW';  // caught: there's no setter
```

The older `getInitialsAttribute()` style works too.

## Relations

This is the one place you need to help a little. `hasMany(Post::class)` returns
a `HasMany`, and nothing in PHP says what it has many *of*. One line fixes that:

```php
/** @return HasMany<Post, $this> */
public function posts(): HasMany
{
    return $this->hasMany(Post::class);
}
```

```php
$user->posts;        // Collection<int, App\Models\Post>
$user->posts_count;  // non-negative-int
$post->user;         // App\Models\User|null
```

If a model has its own collection class, that's what you'll get back.

Do you have your own pivot model? Name it third, and `pivot` knows your methods:

```php
/** @return BelongsToMany<User, $this, Membership> */
public function members(): BelongsToMany
{
    return $this->belongsToMany(User::class)->using(Membership::class);
}
```

## API resources

Tell a resource which model it wraps, and both `$this->title` and
`$this->resource->title` get their types from it:

```php
/** @mixin Post */
final class PostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'title' => $this->title,                   // string
            'author' => $this->resource->user?->name,  // string|null
        ];
    }
}
```

If you have your own base resource with a template, `@extends BaseResource<Post>`
works as well. So does `@property Post $resource`.
