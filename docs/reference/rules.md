# Rules

Some code is perfectly valid PHP and still not what you meant. Rules are for
that.

Two of them are always on, as they only report names that don't exist:
[relation existence](#relation-existence) and
[undefined command input](#undefined-command-input). You turn on the others you
like:

```php title=".mago/worker.php"
use CalebDW\MagoLaravel\LaravelExtension;
use CalebDW\MagoLaravel\Rule;

LaravelExtension::create(
    rules: [
        Rule::EnvCallOutsideConfig,
        Rule::UndefinedConfigName,
        Rule::UnnecessaryCollectionCall,
    ],
);
```

Want them all, including the ones we add later? Use `Rule::cases()`.

Not sure where that script goes? See [Configuration](configuration.md).

## Let Mago fix it

Some rules know the answer as well as the problem. Have a look at what would
change, and then let Mago do it:

```shell
vendor/bin/mago analyze --fix --dry-run
vendor/bin/mago analyze --fix
```

| Before | After |
| --- | --- |
| `Post::where('likes', 5)` | `Post::query()->where('likes', 5)` |
| `Post::make(['title' => 'Hi'])` | `new Post(['title' => 'Hi'])` |
| `$names->toArray()` | `$names->all()` |
| `value('a')` | `'a'` |
| `$names->count() === 0` | `$names->isEmpty()` |
| `! $names->contains('a')` | `$names->doesntContain('a')` |
| `use HasFactory;` | `/** @use HasFactory<PostFactory> */` above it |
| `where('likes', null)` | `whereNull('likes')` |
| `where('title', 'ilike', $search)` | `whereLike('title', $search)` |
| `$post->comments()->orderBy('created_at', 'desc')` | `$post->comments()->latest()` |
| `$query->get()->count()` | `$query->count()` |
| `$query->get()->first()` | `$query->first()` |
| `$query->get()->isEmpty()` | `$query->doesntExist()` |
| `$query->get()->isNotEmpty()` | `$query->exists()` |
| `public function scopeActive()` | `protected function scopeActive()` |
| `Auth::user()` | `$request->user()` |
| `Auth::check()` | `$request->user() !== null` |
| a job without `SerializesModels` | a job with it |
| `SendInvoice::dispatch()` in a transaction | `SendInvoice::dispatch()->afterCommit()` |

Some of these can change what your code does, so they need `--potentially-unsafe`
too, and a quick look from you:

- The ones that drop a `get()`. If `$query` got a limit or a `groupBy()` somewhere
  else, the result could change.
- Scopes and accessors that are no longer public, in case you do call one directly.
- `$request->user()`, in case you gave the request another user.
- `afterCommit()`, as the job then starts a bit later.
- `SerializesModels`, as the job then works with what is in your database by the time
  it runs.

So does `latest()` on a model. It puts the table in front of the column when there
are joins, which is almost always what you want, but it's a different query.

There are [more fixes](fixes.md) that come with `mago lint`.

It only fixes what a rule reports, so turn on the rules you want first. Mago's
own fixes run along with them.

## Relation existence

`Rule::RelationExistence`, always on

Catches relations your model doesn't have:

```php
User::with('psots');                            // caught
User::query()->whereHas('posts.coments');       // caught, on Post
$user->load(['posts:id,title', 'invoices']);    // fine
$user->loadCount('posts as total');             // fine
```

It covers `with()`, `load()`, `has()`, `whereHas()`, `withCount()` and the rest of
the family. Relations you add with `resolveRelationUsing()` count too. If it can't
tell what a name or a model is, it keeps quiet.

The names in your model's `$with` and `$withCount` are checked as well.

## Undefined config name

`Rule::UndefinedConfigName`

Catches names that aren't in your config:

```php
Storage::disk('s4');           // caught: not in filesystems.disks
DB::connection('mysqll');      // caught: not in database.connections
```

It also checks cache stores, queue and broadcast connections, mailers, log
channels and guards.

## Config accessor

`Rule::ConfigAccessor`

Catches config that isn't what you ask for. Laravel doesn't convert it, but throws an
exception:

```php
Config::string('app.name');              // fine
Config::array('app.name');               // caught: that's a string
config()->float('session.lifetime');     // caught: that's an int
Config::string('app.debug', 'default');  // caught: a default doesn't help
```

It reads the config of the application as Mago runs it. Values from `env()` are often
strings, so cast those in your config file: `(int) env('SESSION_LIFETIME', 120)`. Keys
that are missing or `null` are left alone.

## Undefined command input

`Rule::UndefinedCommandInput`, always on

Catches arguments and options your command doesn't have:

```php
protected $signature = 'posts:prune {user} {--force}';

$this->argument('usr');   // caught
$this->option('foce');    // caught
```

## Dispatch arguments

`Rule::DispatchArguments`

Catches jobs and events that you dispatch with the wrong arguments:

```php
class SendInvoice implements ShouldQueue
{
    use Queueable;

    public function __construct(public Invoice $invoice, public string $email) {}
}

SendInvoice::dispatch($invoice, $email);     // fine
SendInvoice::dispatch($invoice);             // caught: it also needs $email
SendInvoice::dispatch($email, $invoice);     // caught: they are the wrong way around
SendInvoice::dispatchIf($paid, $invoice);    // caught: it also needs $email
```

`dispatch()` takes anything and passes it on to your constructor, so without this
you only find out when it runs. It keeps quiet about arguments that could be right,
such as an `?Invoice`.

## Missing translation

`Rule::MissingTranslation`

Catches keys that none of your languages have:

```php
// lang/en/messages.php
return ['welcome' => 'Welcome!'];
```

```php
__('messages.welcome');      // fine
__('messages.welcom');       // caught
Lang::get('messages.bye');   // caught
__('Save changes');          // fine, that's just text
```

One language is enough, so this doesn't tell you what is still to be translated. Keys
of a package, like `shop::messages.welcome`, are checked too if that package is
loaded.

It asks your application, so translations in JSON files or from a loader of your own
count as well. Are they in a database? Then leave this off, unless Mago can reach it.
Blade views aren't checked, as Mago doesn't read those.

## Unique job unique id

`Rule::UniqueJobUniqueId`

Catches unique jobs that get something to work on, but have no `uniqueId()`:

```php
class SyncCompany implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function __construct(public int $companyId) {}
}

SyncCompany::dispatch(1);
SyncCompany::dispatch(2); // never runs if the first one is still waiting
```

Laravel doesn't look at what you pass to a job, so it takes these two for the same.
Add a `uniqueId()` method that returns the company's id, and both will run.

## Unique job unique for

`Rule::UniqueJobUniqueFor`

Catches unique jobs without a `$uniqueFor`. Laravel then keeps the lock until the job
is done, and if a worker dies halfway, that job can't be queued again. A property, a
`uniqueFor()` method and the `UniqueFor` attribute are all fine.

## Job serializes models

`Rule::JobSerializesModels`

Catches queued jobs with a public model in them that don't use `SerializesModels`:

```php
class SendInvoice implements ShouldQueue
{
    public function __construct(public Invoice $invoice) {}
}
```

All of that invoice then goes on the queue, and the job works with it as it was when
you dispatched it. Has it been paid since? The job won't know. With `SerializesModels`
only the id goes on the queue, and the job gets the invoice from your database when it
runs. The `Queueable` trait from `Illuminate\Foundation\Queue` includes it.

## Batched job is batchable

`Rule::BatchedJobIsBatchable`

Catches jobs that can't be in a batch, as they don't use the `Batchable` trait.
Laravel throws an exception for those:

```php
Bus::batch([
    new ResizePhoto($photo),
    [new CropPhoto($photo), new SendPhoto($photo)],
]);
```

It looks at every job in the list, those in a chain as well. A variable or a
collection works too, as long as Mago knows what is in it.

## Batched unique job

`Rule::BatchedUniqueJob`

Catches unique jobs in `Bus::batch()`, `Bus::bulk()` and `Queue::bulk()`. Laravel
only checks if a job is unique when you dispatch it by itself, so there can be two of
it after all.

## Batchable job checks cancellation

`Rule::BatchableJobChecksCancellation`

Catches jobs for a batch that don't look if it was cancelled. Cancelling a batch
doesn't take its jobs off the queue, so each of them has to check:

```php
class GenerateReport implements ShouldQueue
{
    use Batchable, Queueable;

    public function middleware(): array
    {
        return [new SkipIfBatchCancelled()];
    }

    public function handle(): void { /* ... */ }
}
```

`if ($this->batch()?->cancelled()) { return; }` in your `handle()` is just as good.
Do you leave it to a parent, a trait, or a middleware of your own? That's fine too.

## Dispatch in transaction after commit

`Rule::DispatchInTransactionAfterCommit`

Catches queued jobs that you dispatch in a transaction, and that don't wait for it:

```php
DB::transaction(function () use ($order) {
    $order->save();

    SendInvoice::dispatch($order);                  // caught
    SendInvoice::dispatch($order)->afterCommit();   // fine
});
```

A worker can be faster than your transaction, and then the order isn't there yet. And
if the transaction fails, the invoice is sent all the same.

There is more than one way to wait, and they all count: `->afterCommit()`, an
`$afterCommit` property, `ShouldQueueAfterCommit`, and `after_commit` for the
connection in `config/queue.php`. With the `database` driver the jobs are part of
the transaction already, so those are fine as well.

## Deferred provider provides

`Rule::DeferredProviderProvides`

Catches deferred service providers without a `provides()` method. Laravel waits with
those until someone needs what they provide, so if yours doesn't say what that is, it
is never loaded:

```php
class PaymentServiceProvider extends ServiceProvider implements DeferrableProvider
{
    public function register(): void { /* ... */ }

    public function provides(): array
    {
        return [PaymentGateway::class];
    }
}
```

A provider with a `when()` method is fine, as those events load it too.

## Auth in request scope

`Rule::AuthInRequestScope`

Catches `Auth` and `auth()` where you already have the request:

```php
public function show(Request $request)
{
    $user = Auth::user();          // caught
    $user = $request->user();      // the same, without a global
    $admin = Auth::guard('admin')->user();  // fine
}
```

In a form request that is `$this->user()`. It looks at `user()`, `check()` and
`guest()` for the default guard, and only if the request is called `$request`.

## Octane compatibility

`Rule::OctaneCompatibility`

Octane keeps your application in memory, and its singletons with it. This catches the
ones that hold on to the container, the request or the config, as the next request
then gets those as well:

```php
$this->app->singleton(Report::class, fn ($app) => new Report($app));             // caught
$this->app->singleton(Report::class, fn ($app) => new Report($app['request']));  // caught
$this->app->bind(Report::class, fn () => new Report($this->app));                // caught

$this->app->scoped(Report::class, fn ($app) => new Report($app['request']));     // fine
$this->app->bind(Report::class, fn ($app) => new Report($app));                  // fine
$this->app->singleton(Report::class, fn ($app) => new Report($app['files']));    // fine
```

`$this->app` is the one from when Octane started, so it's better to use the `$app`
that Laravel gives you. [Laravel's docs](https://laravel.com/docs/octane#dependency-injection-and-octane)
tell you more. You don't need this rule if you don't use Octane.

## Env call outside config

`Rule::EnvCallOutsideConfig`

Catches `env()` anywhere but in your config files. Once you run
`php artisan config:cache`, Laravel no longer reads your `.env` file, and those
calls return `null`. That tends to show up in production first.

## Unnecessary collection call

`Rule::UnnecessaryCollectionCall`

Catches work that your database could have done:

```php
User::query()->get()->count();              // caught: loads every user to count them
User::all()->where('email', $email);        // caught
User::query()->pluck('id')->max();          // caught

User::query()->count();                     // fine
User::all()->where('initials', 'CW');       // fine, if that's an accessor
```

## Collection count comparison

`Rule::CollectionCountComparison`

```php
$names->count() === 0;    // caught: use isEmpty()
$names->count() > 0;      // caught: use isNotEmpty()
$names->count() > 1;      // fine
```

## Negated collection call

`Rule::NegatedCollectionCall`

```php
! $names->contains('a');    // caught: use doesntContain()
! $names->isEmpty();        // caught: use isNotEmpty()
```

## Missing factory type

`Rule::MissingFactoryType`

```php
use HasFactory;    // caught: which one?

/** @use HasFactory<UserFactory> */
use HasFactory;    // fine
```

It asks the model for its factory, so your own way to find them works too. Without a
factory, it keeps quiet.

Relations and scopes have a type to add as well. [That's in the
linter](fixes.md#relation-type).

## Where null comparison

`Rule::WhereNullComparison`

```php
$query->where('likes', null);          // caught: use whereNull()
$query->where('likes', '!=', null);    // caught: use whereNotNull()
```

These do the same thing, but one of them says so.

## Where ilike comparison

`Rule::WhereIlikeComparison`

```php
$query->where('title', 'ilike', $search);        // caught: use whereLike()
$query->where('title', 'not ilike', $search);    // caught: use whereNotLike()
$query->where('title', 'like', $search);         // fine
```

Only Postgres has `ilike`, and there it's the same query. But `whereLike()` works on
the other databases as well, so your tests could run on SQLite.

A plain `like` stays, as it depends on the database whether it minds capitals.

## Order by created at

`Rule::OrderByCreatedAt`

```php
$query->orderBy('created_at', 'desc');    // caught: use latest()
$query->orderBy('created_at');            // caught: use oldest()
```

It leaves models alone that have another name for that column.

## Unnecessary to array

`Rule::UnnecessaryToArray`

Catches `toArray()` on a collection of plain values, like strings. There is
nothing in it to convert, so `all()` gives you the same array for less work.

## Model appends

`Rule::ModelAppends`

Catches names in `$appends` that have no accessor, and columns, which are there
anyway.

## Useless construct

`Rule::UselessConstruct`

Catches `value('a')` and `with($user)`, which hand back what you gave them.

## Model make

`Rule::ModelMake`

Catches `Post::make([...])`. It sets up a whole query just to create a model, and
`new Post([...])` gives you the same thing.

## Model method visibility

`Rule::ModelMethodVisibility`

Catches scopes and accessors that aren't `protected`:

```php
#[Scope]
public function active(Builder $query): void { /* ... */ }   // caught

public function fullName(): Attribute { /* ... */ }          // caught

protected function initials(): Attribute { /* ... */ }       // fine
```

You write `User::query()->active()` and `$user->full_name`, and Laravel calls the
method for you. If it's public, someone may call it directly by accident. If it's
private, Laravel can't reach it at all. A method that a parent, a trait or an
interface wants to be public is left alone.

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

To turn one off everywhere, including the two that are always on:

```toml title="mago.toml"
[analyzer]
ignore = ["laravel/eloquent/laravel-relation-existence"]
```
