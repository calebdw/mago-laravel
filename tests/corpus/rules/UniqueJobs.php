<?php

declare(strict_types=1);

namespace Corpus\Rules;

use App\Models\Post;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\SerializesModels;

abstract class SyncAny implements ShouldQueue, ShouldBeUnique
{
    public function __construct(
        public int $number,
    ) {}
}

// @mago-expect analysis:laravel/eloquent/laravel-unique-job-unique-id
final class SyncPost implements ShouldQueue, ShouldBeUnique
{
    use SerializesModels;

    public int $uniqueFor = 60;

    public function __construct(
        public Post $post,
    ) {}
}

// @mago-expect analysis:laravel/eloquent/laravel-unique-job-unique-id
// @mago-expect analysis:laravel/eloquent/laravel-unique-job-unique-for
final class SyncLater extends SyncAny implements ShouldBeUniqueUntilProcessing {}

// @mago-expect analysis:laravel/eloquent/laravel-unique-job-unique-for
final class SyncAll implements ShouldQueue, ShouldBeUnique {}

final class SyncNumber extends SyncAny
{
    public int $uniqueFor = 60;

    public function uniqueId(): string
    {
        return (string) $this->number;
    }
}

final class SyncFixed extends SyncAny
{
    public string $uniqueId = 'fixed';

    public function uniqueFor(): int
    {
        return 60;
    }
}

final class SyncPlain implements ShouldQueue, ShouldBeUnique
{
    public int $uniqueFor = 60;

    public function __construct() {}
}

// A listener, which gets a service there.
final class SyncListener implements ShouldQueue, ShouldBeUnique
{
    public int $uniqueFor = 60;

    public function __construct(
        public Mailer $mailer,
    ) {}
}

#[UniqueFor(60)]
abstract class SyncTimed implements ShouldQueue, ShouldBeUnique {}

final class SyncTimedPosts extends SyncTimed {}

final class SyncAnything implements ShouldQueue
{
    public function __construct(
        public int $number,
    ) {}
}
