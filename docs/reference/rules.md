# Rules

Some code is perfectly valid and still not what you meant. Rules are for that.
They're all off by default, and you turn on the ones you like:

```php title=".mago/worker.php"
use CalebDW\MagoLaravel\LaravelExtension;
use CalebDW\MagoLaravel\Rule;

LaravelExtension::create(
    forwardModelCalls: true,
    rules: [
        Rule::ModelForwardingToBuilder,
        Rule::ModelStaticForwardingToBuilder,
    ],
);
```

Want them all, including the ones we add later? Use `Rule::cases()`.

Not sure where that script goes? See [Configuration](configuration.md).

## Model forwarding to builder

`Rule::ModelForwardingToBuilder`

Catches query methods called on a model you already have:

```php
$post = Post::query()->findOrFail(1);

$post->first();       // caught: this is the first post in the table, not this one
$post->with('user');  // caught: you probably wanted load()
```

It looks like you're asking about `$post`, but Laravel starts a new query for all
posts. If that is what you want, write `Post::query()->first()`.

Methods that do act on the model, like `$post->increment('likes')`, are fine.

## Model static forwarding to builder

`Rule::ModelStaticForwardingToBuilder`

Catches queries that don't start with `query()`:

```php
Post::where('likes', '>', 5);           // caught
Post::query()->where('likes', '>', 5);  // fine
Post::with('user');                     // fine, it's a real method
```

This one is about style, for teams that want one way to start a query. Leave
`forwardModelCalls` off and Mago already warns about most of these. With it on,
you get this clearer message, and Mago still knows the type of the result.

## Ignoring a rule

Like any other Mago issue, with the rule's code:

```php
// @mago-expect analysis:laravel/eloquent/laravel-model-forwarding-to-builder
$post->first();
```
