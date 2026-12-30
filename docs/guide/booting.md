# Booting your application

A lot of Laravel only makes sense once it's running. Which casts does this model
have? Which table does it use? Did a trait swap its collection? You can read the
source all day and still guess wrong.

So the extension doesn't guess. It boots your application, creates the model,
and asks it.

## What that means for you

It's the same startup `php artisan` goes through before running a command. All
your service providers get registered and booted, and so do your packages'.

Usually you'll never notice. But if a provider does something on boot that you
wouldn't want happening on every analysis, like calling an API, now's the time
to know about it. See [skipping work](#skipping-work-during-analysis) below.

Your models are also loaded and created with `new`, so any code in a model's
constructor runs too.

## What it leaves alone

- **Your database.** The extension never queries it, and you don't need one
  running.
- **Your migrations.** They're read like any other text file, never run.
- **Your routes and controllers.** Nothing handles a request.

## When your app won't boot

The analysis stops, and you get to see why:

```text
Could not boot your Laravel application in `/srv/app`: ...
```

We could carry on without it, but then you'd be staring at hundreds of errors
about models that are perfectly fine. One real error is a lot more useful.

## Skipping work during analysis

There's a constant for that. We define `__MAGO_RUNNING__` right before your
application boots, so you can check for it anywhere in your app:

```php
public function boot(): void
{
    if (defined('__MAGO_RUNNING__')) {
        return;
    }

    // ...
}
```

Coming from PHPStan? It's the same idea as `__PHPSTAN_RUNNING__`.

Your app otherwise runs in its normal environment, with the same `.env` and
config as always. That's on purpose: the closer it is to your real app, the more
the analysis gets right.

!!! note

    Files that Composer loads for you, listed under `autoload.files`, run before
    your application boots. The constant isn't there yet at that point.
