![Mago Laravel](assets/mago-laravel.webp){ .banner width="1404" height="804" }

# Teaching Mago about Laravel's magic

[Mago](https://mago.carthage.software/) is a really fast PHP analyzer. Laravel,
on the other hand, does a lot of its work at runtime: columns that turn into
properties, static calls that end up on a query builder, scopes that lose their
prefix. Mago can't see any of that by itself, so your models come back as
`mixed` and your typos go unnoticed.

This extension fills in the gaps:

```php
$user->email;                  // string|null, straight from your migration
$user->status;                 // App\Status, because you cast it
$user->posts;                  // PostCollection<int, App\Models\Post>
$user->emial;                  // caught!

User::query()->where('name', 'Caleb');  // Builder<App\Models\User>
User::query()->find(1);                 // App\Models\User|null
User::query()->find([1, 2]);            // Collection<int, App\Models\User>
User::query()->pluck('email');          // Collection<int, string|null>
Post::query()->recent()->first();       // App\Models\Post|null, through your own scope

config('app.name');            // string|null
```

You don't have to annotate your columns, and you don't need a database running.

!!! warning "It's still young"

    Models and queries are in good shape, but plenty of Laravel isn't covered
    yet. [What works today](about/status.md) has the honest list.

<div class="grid cards" markdown>

- :material-rocket-launch:{ .lg .middle } **Get started**

    ---

    Install it, add a line to `mago.toml`, and you're off.

    [:octicons-arrow-right-24: Installation](getting-started/installation.md)

- :material-table-column:{ .lg .middle } **Model properties**

    ---

    How `$user->email` gets its type, and what to do when it doesn't.

    [:octicons-arrow-right-24: Model properties](guide/model-properties.md)

- :material-database-search:{ .lg .middle } **Queries**

    ---

    `User::query()`, scopes, `pluck()`, and your own builders and collections.

    [:octicons-arrow-right-24: Queries](guide/queries.md)

- :material-tune:{ .lg .middle } **Configuration**

    ---

    For when your migrations live somewhere unusual.

    [:octicons-arrow-right-24: Configuration](reference/configuration.md)

</div>

It's built by the maintainer of [phpstan-laravel](https://phpstan-laravel.dev/),
and the two share their framework types.
