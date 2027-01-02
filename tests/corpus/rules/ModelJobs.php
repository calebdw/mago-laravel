<?php

declare(strict_types=1);

namespace Corpus\Rules;

use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\SerializesModels;

abstract class PublishAny implements ShouldQueue
{
    public static ?User $last = null;

    public function __construct(
        public Post $post,
    ) {}
}

// @mago-expect analysis:laravel/eloquent/laravel-job-serializes-models
final class Publish extends PublishAny {}

// @mago-expect analysis:laravel/eloquent/laravel-job-serializes-models
final class PublishFor implements ShouldQueue
{
    public function __construct(
        public Post $post,
        public ?User $user = null,
    ) {}
}

final class PublishFresh extends PublishAny
{
    use SerializesModels;
}

final class PublishQueued extends PublishAny
{
    use Queueable;
}

final class PublishByHand extends PublishAny
{
    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        return ['post' => $this->post->getKey()];
    }
}

final class PublishById implements ShouldQueue
{
    public function __construct(
        public int $post,
    ) {}
}

final class PublishQuietly implements ShouldQueue
{
    public function __construct(
        protected Post $post,
    ) {}

    public function handle(): void
    {
        $this->post->save();
    }
}

final class PublishNow
{
    public function __construct(
        public Post $post,
    ) {}
}
