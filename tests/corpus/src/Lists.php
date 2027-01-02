<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Post;
use App\Status;
use Illuminate\Support\Collection;

final class Lists
{
    /** @return array{total: int, posts: list<array{id: int, title: string}>} */
    public function nested(): array
    {
        $posts = Post::query()
            ->get()
            ->map(static fn(Post $post): array => ['id' => 1, 'title' => 'x'])
            ->all();

        return ['total' => 1, 'posts' => $posts];
    }

    /** @return list<object> */
    public function classes(): array
    {
        return Post::query()->get()->all();
    }

    /** @return list<string>|null */
    public function choice(bool $any): ?array
    {
        return $any ? Post::query()->pluck('title')->all() : null;
    }

    /** @return list<array<string, mixed>> */
    public function collected(): array
    {
        return collect(Status::cases())
            ->map(static fn(Status $status): array => ['name' => $status->name])
            ->all();
    }

    /** @return list<string> */
    public function range(): array
    {
        return Collection::range(1, 3)->map(static fn(int $number): string => 'x' . $number)->all();
    }

    /** @return list<Post> */
    public function gaps(): array
    {
        // @mago-expect analysis:invalid-return-statement
        return Post::query()->get()->filter(static fn(Post $post): bool => $post->title !== '')->all();
    }

    /** @return array{posts: list<Post>} */
    public function changed(): array
    {
        $posts = Post::query()->get()->all();
        unset($posts[0]);

        // @mago-expect analysis:invalid-return-statement
        return ['posts' => $posts];
    }

    /** @return array{posts: list<Post>} */
    public function itself(bool $any): array
    {
        $posts = Post::query()->get()->all();
        $posts = $any ? $posts : [];

        return ['posts' => $posts];
    }

    /** @return array{posts: list<Post>} */
    public function sorted(): array
    {
        $posts = Post::query()->get()->all();
        asort($posts);

        // @mago-expect analysis:invalid-return-statement
        return ['posts' => $posts];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function detailed(): Collection
    {
        return Post::query()->get()->toBase()->map(static fn(Post $post): array => $post->only(['title']));
    }

    /** @return list<array{title: int}> */
    public function wrongItem(): array
    {
        // @mago-expect analysis:invalid-return-statement
        return Post::query()->get()->map(static fn(Post $post): array => ['title' => 'x'])->all();
    }
}
