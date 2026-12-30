# Teaching Mago about Laravel's magic

Laravel leans on magic: dynamic Eloquent properties, method forwarding, scopes,
facades. [Mago](https://mago.carthage.software/) is fast, but on its own it sees
almost none of that, so your models come back as `mixed`.

This extension closes that gap. It boots your application once per worker, reads
your migrations, and ships precise types for the framework:

```php
$user->email;                         // string|null, from the migration
$user->status;                        // App\Status, from the cast
$user->posts;                         // App\Models\PostCollection<int, App\Models\Post>
$user->emial;                         // reported

User::where('name', 'Caleb');         // Builder<App\Models\User>
User::find(1);                        // App\Models\User|null
User::find([1, 2]);                   // Collection<int, App\Models\User>
Post::recent()->first();              // App\Models\Post|null, through a scope
```

None of it needs annotations in your code, or a database.

!!! warning "Early development"

    Models, queries and relations are covered. Macros, configuration and
    validation are not yet, and neither are Laravel specific rules. See
    [what is supported](about/status.md).

<div class="grid cards" markdown>

- :material-rocket-launch:{ .lg .middle } **Get started**

    ---

    One Composer package and one line in `mago.toml`.

    [:octicons-arrow-right-24: Installation](getting-started/installation.md)

- :material-table-column:{ .lg .middle } **Model properties**

    ---

    Columns, casts, accessors and relations.

    [:octicons-arrow-right-24: Model properties](guide/model-properties.md)

- :material-database-search:{ .lg .middle } **Queries**

    ---

    Forwarded calls, scopes, custom builders and collections.

    [:octicons-arrow-right-24: Queries](guide/queries.md)

- :material-tune:{ .lg .middle } **Configuration**

    ---

    Migration paths, SQL parsers and workers.

    [:octicons-arrow-right-24: Configuration](reference/configuration.md)

</div>

From the maintainer of [phpstan-laravel](https://phpstan-laravel.dev/), whose
types it shares.
