<?php

declare(strict_types=1);

namespace Corpus\Rules;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ModelCache
{
    /**
     * @template T of Model
     *
     * @param class-string<T> $_model
     *
     * @return ModelCollection<int, T>
     */
    public static function get(string $_model): ModelCollection
    {
        return new ModelCollection();
    }

    /** @return ModelCollection<int, User> */
    public function all(): ModelCollection
    {
        return new ModelCollection();
    }
}

/**
 * @param Builder<User> $query
 * @param Collection<int, string> $names
 * @param Collection<int, User> $users
 */
function collections(User $user, Builder $query, Collection $names, Collection $users): void
{
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-collection-call
    User::query()->get()->count();
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-collection-call
    User::all()->count();
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-collection-call
    User::all()->first();
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-collection-call
    User::query()->where('id', 1)->get()->first();
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-collection-call
    User::query()->get()->where('email', 'a');
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-collection-call
    User::query()->get()->contains('email', 'a');
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-collection-call
    User::query()->pluck('id')->sum();
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-collection-call
    $query->get()->isEmpty();
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-collection-call
    $user->posts()->get()->take(2);
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-collection-call
    DB::table('users')->get()->count();
    // @mago-expect analysis:laravel/eloquent/laravel-unnecessary-to-array
    $names->toArray();

    User::query()->count();
    User::all()->first(static fn(User $user): bool => $user->email === null);
    User::query()->get()->where('initials', 'CW');
    User::query()->groupBy('name')->get()->count();
    User::query()->get()->map(static fn(User $user): int => $user->id)->sum();
    $names->count();
    ModelCache::get(User::class)->find(1);
    (new ModelCache())->all()->count();
    $users->pluck('id')->sum();
    $users->toArray();
}

function functions(callable $callback, mixed $value): void
{
    // @mago-expect analysis:laravel/eloquent/laravel-env-call-outside-config
    env('APP_KEY');
    // @mago-expect analysis:laravel/eloquent/laravel-useless-construct
    value('a');
    // @mago-expect analysis:laravel/eloquent/laravel-useless-construct
    with('a');

    value(static fn(): string => 'a');
    value($value);
    with('a', $callback);
}
