<?php

declare(strict_types=1);

namespace Corpus\Rules;

use App\Models\Post;
use App\Models\User;
use Closure;
use Countable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Events\Dispatchable as EventDispatchable;
use Stringable;

class SendInvoice
{
    use Dispatchable;

    /** @param list<array{id: int}> $lines */
    public function __construct(
        public string $email,
        public int $number,
        public ?User $user = null,
        public array $lines = [],
        public float $total = 0.0,
        public ?Closure $then = null,
        public Countable|null $items = null,
        public mixed $extra = null,
    ) {}

    public static function resend(): void
    {
        // This could be another class, with another constructor.
        self::dispatch('a');
    }
}

final class SendReminder extends SendInvoice
{
    public function again(): void
    {
        // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
        self::dispatch('a');
    }
}

class Cleanup
{
    use Dispatchable;

    public static function again(): void
    {
        // Nightly has a constructor.
        static::dispatch('a');
    }
}

final class Nightly extends Cleanup
{
    public function __construct(string ...$folders)
    {
        unset($folders);
    }
}

abstract class Import
{
    use Dispatchable;
}

/** @template TSubject of User|Post */
final class Index
{
    use Dispatchable;

    /** @param TSubject $subject */
    public function __construct(
        public object $subject,
    ) {}
}

final class InvoiceSent
{
    use EventDispatchable;

    public function __construct(
        public int $number,
    ) {}
}

final class Custom
{
    use Dispatchable;

    public static function dispatch(string $name): string
    {
        return $name;
    }
}

/**
 * @param list<string> $list
 * @param array{email: string, number: int} $fields
 */
function dispatches(Post $post, User $user, ?User $maybe, Stringable $text, array $list, array $fields, mixed $any): void
{
    SendInvoice::dispatch('a', 1);
    SendInvoice::dispatch($text, 1);
    SendInvoice::dispatch('a', 1, $maybe, [['id' => 1]], 2, static fn(): int => 1);
    SendInvoice::dispatch('a', 1, items: $user->posts);
    SendInvoice::dispatch($any, $any, extra: $post);
    SendInvoice::dispatch(number: 1, email: 'a');
    SendInvoice::dispatch('a', 1, lines: [['id' => 'x']]);
    SendInvoice::dispatch(...$list);
    SendInvoice::dispatch(...$fields);
    SendInvoice::dispatchIf(true, 'a', 1);
    SendInvoice::dispatchUnless(static fn(): bool => true, 'a', 1);
    SendInvoice::dispatchIf(number: 1, boolean: true, email: 'a');
    SendInvoice::dispatchSync('a', 1);
    Cleanup::dispatch();
    Cleanup::dispatchIf(true);
    Nightly::dispatch();
    Nightly::dispatch('a', 'b', 'c');
    Index::dispatch($post);
    InvoiceSent::dispatch(1);
    Custom::dispatch('a');

    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    SendInvoice::dispatch();
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    SendInvoice::dispatchSync('a');
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    SendInvoice::dispatch(1, 'a');
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    SendInvoice::dispatchAfterResponse('a', 1, $post);
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    SendInvoice::dispatchIf(true, 1, 1);
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    SendInvoice::dispatchUnless(true, 'a');
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    SendInvoice::dispatchIf(number: 'a', boolean: true, email: 'a');
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    SendInvoice::dispatch('a', 1, emial: 'a');
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    Cleanup::dispatch('a');
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    Cleanup::dispatchUnless(true, 'a');
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    Nightly::dispatch('a', 1);
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    Index::dispatch(new Nightly());
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    InvoiceSent::dispatch('a');
    // @mago-expect analysis:laravel/eloquent/laravel-dispatch-arguments
    InvoiceSent::broadcast(1, 2);
}
