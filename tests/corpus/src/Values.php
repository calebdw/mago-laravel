<?php

declare(strict_types=1);

namespace Corpus;

use App\Http\PlainResource;
use App\Models\Invoice;
use App\Models\Post;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

function facadeClosures(): void
{
    \Mago\confirm(DB::transaction(static fn(): string => 'x'), "string('x')");
    \Mago\confirm(Cache::remember('key', 60, static fn(): ?Post => Post::query()->first()), 'App\Models\Post|null');
}

function attributes(Post $post): void
{
    \Mago\confirm($post->getKey(), 'non-negative-int');
    \Mago\confirm($post->getRouteKey(), 'non-negative-int');
    \Mago\confirm($post->getAttribute('title'), 'string');
    \Mago\confirm($post->getOriginal('title'), 'string');
    \Mago\confirm($post->getOriginal('user'), 'mixed');
    \Mago\confirm($post->getOriginal('title', static fn(): int => 1), 'int(1)|string');
    \Mago\confirm($post->getRawOriginal('title'), 'string');
    \Mago\confirm($post->getRawOriginal('created_at'), 'null|string');
    \Mago\confirm($post->getRawOriginal('id'), 'mixed');
    \Mago\confirm(Post::query()->aggregate('max', ['id']), 'non-negative-int|null');
    \Mago\confirm(Post::query()->aggregate('count'), 'int|null');
    \Mago\confirm(Post::query()->valueOrFail('title'), 'string');
    \Mago\confirm(Post::query()->max('id'), 'non-negative-int|null');
    \Mago\confirm(Post::query()->min('posts.title'), 'null|string');
}

/**
 * @param Collection<int, array{name: string, age: int, height: float|null}> $rows
 * @param Collection<int, Collection<int, Post>> $nested
 */
function collectionResults(Collection $rows, Collection $nested): void
{
    \Mago\confirm($rows->sum('age'), 'int');
    \Mago\confirm($rows->sum('height'), 'float|int');
    \Mago\confirm($rows->sum(static fn(array $row): int => $row['age']), 'int');
    \Mago\confirm($rows->max('name'), 'null|string');
    \Mago\confirm($rows->value('name'), 'null|string');
    \Mago\confirm($rows->value('name', 1), 'int(1)|string');
    \Mago\confirm($rows->countBy('name'), 'Illuminate\Support\Collection<string, int>');
    \Mago\confirm(
        $rows->select('name')->first(),
        "array{'name': string}|null",
    );
    \Mago\confirm(
        $rows->keyBy('name'),
        "Illuminate\Support\Collection<string, array{'age': int, 'height': float|null, 'name': string}>",
    );
    \Mago\confirm($rows->groupBy('name')->keys()->first(), 'null|string');
    \Mago\confirm($rows->groupBy(['name', 'age'])->first()?->keys()->first(), 'int|null');
    \Mago\confirm($nested->collapse(), 'Illuminate\Support\Collection<int, App\Models\Post>');
    \Mago\confirm($nested->flatten(), 'Illuminate\Support\Collection<int, App\Models\Post>');
}

/**
 * @param Collection<int, array<string, Post>> $maps
 * @param Collection<string, non-empty-array<string, int>> $totals
 * @param array{name: string, owner: array{name: string, age: int}} $data
 * @param array<string, array<string, int>|string> $nested
 */
function flattened(Collection $maps, Collection $totals, array $data, array $nested): void
{
    \Mago\confirm($maps->collapseWithKeys(), 'Illuminate\Support\Collection<string, App\Models\Post>');
    \Mago\confirm($totals->dot(), 'Illuminate\Support\Collection<string, int>');
    \Mago\confirm(Arr::dot($data), 'array<string, int|string>');
    \Mago\confirm(Arr::dot($nested), 'array<string, array{}|int|string>');
}

/**
 * @param array{user: array{name: string, age?: int}, tags: list<string>} $data
 * @param list<Post> $posts
 */
function arrays(array $data, array $posts, string $unknown): void
{
    \Mago\confirm(Arr::get($data, 'user.name'), 'string');
    \Mago\confirm(Arr::get($data, 'user.age'), 'int|null');
    \Mago\confirm(Arr::get($data, 'user.age', static fn(): string => 'x'), "int|string('x')");
    \Mago\confirm(Arr::get($data, $unknown), 'mixed');
    \Mago\confirm(Arr::only($data, ['tags']), "array{'tags': list<string>}");
    \Mago\confirm(Arr::except($data, 'user'), "array{'tags': list<string>}");
    \Mago\confirm(Arr::pluck($posts, 'title'), 'list<string>');
    \Mago\confirm(Arr::pluck($posts, 'title', 'id'), 'array<non-negative-int, string>');
    \Mago\confirm(Arr::keyBy($posts, 'title'), 'array<string, App\Models\Post>');
    \Mago\confirm(Arr::map($posts, static fn(Post $post): string => $post->title), 'list<string>');
    \Mago\confirm(data_get($data, 'user.name'), 'string');
    \Mago\confirm(data_get($posts, '*.title'), 'list<string>');
}

/** @param Collection<int, Invoice> $invoices */
function resources(Invoice $invoice, Collection $invoices): void
{
    \Mago\confirm($invoice->toResource(), 'App\Http\InvoiceResource');
    \Mago\confirm($invoice->toResource(PlainResource::class), 'App\Http\PlainResource');
    \Mago\confirm(
        $invoices->toResourceCollection(),
        'Illuminate\Http\Resources\Json\AnonymousResourceCollection<int, App\Http\InvoiceResource>',
    );
}

function serialized(\App\Models\User $user, \App\Models\Invoice $invoice): void
{
    $array = $user->toArray();
    \Mago\confirm($array, "array{'created_at'?: null|string, 'documented'?: int, 'email'?: null|string, 'id'?: non-negative-int, 'name'?: string, 'role'?: string('admin')|string('member'), 'secret'?: non-empty-string, 'seen_at'?: null|string, 'settings'?: array<array-key, mixed>, 'status'?: string, 'updated_at'?: null|string, ...<string, mixed>}");
    \Mago\confirm($user->attributesToArray()['status'] ?? null, 'null|string');
    \Mago\confirm($invoice->toArray()['deleted_at'] ?? null, 'null|string');
    \Mago\confirm($user->toArray()['posts'] ?? null, 'mixed');
}

/**
 * @param array<string, int> $counts
 * @param list<array{name: string, tags?: list<string>}> $rows
 * @param 'user.name'|'user.age' $path
 * @param array{user: array{name: string, age?: int}} $data
 */
function paths(array $counts, array $rows, string $path, array $data, string $key, int $id, ?string $maybe): void
{
    \Mago\confirm(Arr::get($counts, $key), 'int|null');
    \Mago\confirm(Arr::get($counts, $key, 'none'), "int|string('none')");
    \Mago\confirm(Arr::get($counts, null), 'array<string, int>');
    \Mago\confirm(Arr::get($counts, $maybe), 'mixed');
    \Mago\confirm(Arr::get($data, $path), 'int|null|string');
    \Mago\confirm(Arr::get($data, $key), 'mixed');
    \Mago\confirm(data_get($rows, [$id, 'name']), 'null|string');
    \Mago\confirm(data_get($rows, '*.tags.*'), 'list<string>');
    \Mago\confirm(data_get(new \App\Models\User(), 'email', 5), 'int(5)|string');
    \Mago\confirm(data_get(collect($counts), 'posts'), 'int|null');
}
