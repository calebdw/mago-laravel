# Factories, auth and macros

These three have one thing in common: what you get depends on how *your* app is
set up. Since it's already booted, the extension can just look.

## Factories

You get your own factory class back, so your states work:

```php
User::factory()->admin()->create();     // App\Models\User
User::factory(3)->admin()->create();    // Collection<int, App\Models\User>
User::factory()->hasPosts(3)->make();   // App\Models\User
```

Give your factory an `@extends` tag, so it's clear what it makes:

```php
/** @extends Factory<User> */
final class UserFactory extends Factory
```

If a factory is passed to you as a parameter, we can't see whether it had a
count. In that case we assume it makes one model.

## The logged-in user

`auth()->user()`, `Auth::user()` and `$request->user()` return the model from
your `auth` config:

```php
auth()->user();         // App\Models\User|null
auth('web');            // Illuminate\Auth\SessionGuard
```

Got several guards with different models? Then you get all of them as a union,
because the guard can change while your app runs. An `instanceof` check narrows
it down.

## Macros

Whatever your service providers register is there, mixins included. Carbon
macros work too:

```php
Str::macro('shout', fn (string $value): string => strtoupper($value) . '!');

Str::shout('hello');  // string
Str::shout();         // caught: it needs a value
```

The types come from the closure, so give it a return type. Without one, you'll
get `mixed`.
