# Model properties

`@property` tags always win. Everything below applies to properties you have not
documented.

## Columns

Columns come from `database/migrations` and the dumps in `database/schema`,
including later changes to a table:

```php
Schema::create('users', function (Blueprint $table) {
    $table->id();
    $table->string('email')->nullable();
    $table->enum('role', ['admin', 'member']);
    $table->timestamps();
});
```

```php
$user->id;          // non-negative-int
$user->email;       // string|null
$user->role;        // 'admin'|'member'
$user->created_at;  // Illuminate\Support\Carbon|null

$user->email = 42;  // reported
```

## Casts

Both `$casts` and `casts()` are read, and a cast can have a different type for
reading and writing:

```php
protected function casts(): array
{
    return [
        'seen_at' => 'immutable_datetime',
        'settings' => 'array',
        'status' => Status::class,
    ];
}
```

```php
$user->status;                   // App\Status
$user->settings;                 // array<array-key, mixed>
$user->seen_at;                  // Carbon\CarbonImmutable|null
$user->seen_at = '2026-01-01';   // fine
```

For custom casts, document what `CastsAttributes` gets and sets:

```php
/** @implements CastsAttributes<Money, Money|int> */
final class MoneyCast implements CastsAttributes
```

## Accessors

Describe the types an `Attribute` gets and sets. Use `never` for a side it does
not have:

```php
/** @return Attribute<string, never> */
protected function displayName(): Attribute
{
    return Attribute::get(fn () => ucfirst($this->name));
}
```

```php
$user->display_name;         // string
$user->display_name = 'x';   // reported
```

`getInitialsAttribute()` accessors work too, using their return type.

## Relations

Relations need their generic types, as Mago cannot tell which model
`hasMany()` was given from the return type alone:

```php
/** @return HasMany<Post, $this> */
public function posts(): HasMany
{
    return $this->hasMany(Post::class);
}
```

```php
$user->posts;         // App\Models\PostCollection<int, App\Models\Post>
$user->posts_count;   // non-negative-int
$post->user;          // App\Models\User|null
```
