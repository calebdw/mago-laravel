<?php

declare(strict_types=1);

namespace Corpus\Rules;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

class Notify implements ShouldQueue
{
    use Queueable;
}

final class NotifyBare implements ShouldQueue
{
    use Dispatchable;
}

final class NotifyAfter extends Notify
{
    public $afterCommit = true;
}

final class NotifyPatient extends Notify
{
    public $connection = 'patient';
}

final class NotifyWaits extends Notify
{
    public function __construct()
    {
        $this->afterCommit();
    }
}

class NotifyContract implements ShouldQueueAfterCommit
{
    use Queueable;
}

final class NotifyEager extends NotifyContract
{
    public $afterCommit = false;
}

final class NotifyPlain
{
    use Dispatchable;
}

function transactions(User $user, Connection $connection, bool $flag): void
{
    Notify::dispatch();
    DB::transaction(static function () use ($user): void {
        Notify::dispatch()->afterCommit();
        Notify::dispatch()->onQueue('mail')->beforeCommit()->afterCommit();
        Notify::dispatch()->onConnection('patient');
        Notify::dispatch()->onConnection('database');
        Notify::dispatch()->afterResponse();
        NotifyAfter::dispatch();
        NotifyPatient::dispatch();
        NotifyWaits::dispatch();
        NotifyContract::dispatch();
        dispatch(new NotifyContract());
        NotifyEager::dispatch()->afterCommit();
        NotifyPlain::dispatch();
        Notify::dispatchSync();
        Bus::dispatch(new Notify());
        DB::afterCommit(static fn(): PendingDispatch => Notify::dispatch());
        $user->posts->map(static fn(): PendingDispatch => Notify::dispatch());
        $pending = Notify::dispatch();
        $pending->afterCommit();
    });
    // Laravel lets go of what this returns after the transaction.
    DB::transaction(static fn(): PendingDispatch => Notify::dispatch());
    DB::transaction(static function (): PendingDispatch {
        return Notify::dispatch();
    });

    DB::transaction(static function () use ($user, $flag): void {
        // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
        Notify::dispatch();
        // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
        NotifyBare::dispatch();
        // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
        dispatch(new Notify());
        // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
        Notify::dispatch()->onQueue('mail')->delay(5);
        // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
        Notify::dispatch()->afterCommit()->beforeCommit();
        // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
        NotifyPatient::dispatch()->onConnection('redis');
        // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
        NotifyAfter::dispatch()->beforeCommit();
        // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
        NotifyEager::dispatch();
        if ($flag) {
            // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
            Notify::dispatchIf($flag);
        }

        // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
        $user->posts->each(static fn(): PendingDispatch => Notify::dispatch());
        $user->posts->each(static function () use ($user): void {
            $user->save();
            // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
            Notify::dispatch();
        });
    });
    $connection->transaction(static function (): void {
        DB::transaction(static function (): void {
            // @mago-expect analysis:laravel/eloquent/laravel-dispatch-in-transaction-after-commit
            Notify::dispatch();
        });
    });
}
