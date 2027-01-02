<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Invoice;
use App\Models\Post;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** @template TModel of Model */
final class CustomTypes
{
    /** @return builder-of<Post> */
    public function posts(): Builder
    {
        return Post::query();
    }

    /** @return builder-of<User, 'posts'> */
    public function userPosts(): Builder
    {
        return Post::query();
    }

    /** @return ($many is true ? collection-of<Post> : factory-of<Invoice>) */
    public function either(bool $many = true): object
    {
        return $many ? new Collection() : Invoice::factory();
    }

    /** @return builder-of<TModel> */
    public function query(): Builder
    {
        return Post::query();
    }

    /** @param (Closure(builder-of<Post>, relation-of<User, 'posts'>): mixed)|null $callback */
    public static function each(?Closure $callback = null): void {}

    /** @param array<model-property<Post>, mixed> $attributes */
    public static function fill(array $attributes): void
    {
        $attributes['title'] = 'x';
        var_dump($attributes['name']);
    }
}

/** @param CustomTypes<User> $types */
function custom_types(CustomTypes $types): void
{
    \Mago\confirm($types->posts(), 'Illuminate\Database\Eloquent\Builder<App\Models\Post>');
    \Mago\confirm($types->userPosts(), 'Illuminate\Database\Eloquent\Builder<App\Models\Post>');
    \Mago\confirm($types->either(), 'App\Models\PostCollection<int, App\Models\Post>');
    \Mago\confirm($types->either(false), 'Database\Factories\InvoiceFactory');
    \Mago\confirm($types->query(), 'Illuminate\Database\Eloquent\Builder<App\Models\User>');
    CustomTypes::fill(['title' => 'x']);
    CustomTypes::each(static function ($query, $relation): void {
        \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\Post>');
        \Mago\confirm($relation, 'Illuminate\Database\Eloquent\Relations\HasMany<App\Models\Post, App\Models\User>');
    });
}

/** @return builder-of<User, 'posts'> */
function postsOfUser(): Builder
{
    return Post::query();
}

/**
 * @template T of Model
 *
 * @param class-string<T> $model
 *
 * @return collection-of<T>
 */
function allOf(string $model): Collection
{
    return $model::query()->get();
}

/**
 * @param Closure(builder-of<Post>): mixed $callback
 * @param model-property<Post> $order
 */
function eachPost(Closure $callback, string $order = 'id'): void
{
    $callback(Post::query()->orderBy($order));
}

/** @param class-string<User> $class */
function custom_functions(string $class): void
{
    \Mago\confirm(postsOfUser(), 'Illuminate\Database\Eloquent\Builder<App\Models\Post>');
    \Mago\confirm(allOf(Post::class), 'App\Models\PostCollection<int, App\Models\Post>');
    \Mago\confirm(allOf($class), 'Illuminate\Database\Eloquent\Collection<int, App\Models\User>');
    eachPost(static function ($query): void {
        \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\Post>');
    }, order: 'title');
}
