<?php

declare(strict_types=1);

namespace Corpus\Rules;

use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\SkipIfBatchCancelled;

abstract class ReportAny implements ShouldQueue
{
    use Batchable;

    public function handle(): void
    {
        $this->run();
    }

    protected function run(): void {}
}

// @mago-expect analysis:laravel/eloquent/laravel-batchable-job-checks-cancellation
final class ReportSales extends ReportAny {}

final class ReportReturns extends ReportAny
{
    protected function run(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }
    }
}

// @mago-expect analysis:laravel/eloquent/laravel-batchable-job-checks-cancellation
class ReportStock implements ShouldQueue
{
    use Batchable;

    /** @return list<object> */
    public function middleware(): array
    {
        return [new RateLimited('reports')];
    }

    public function handle(): void
    {
        // Does not look at $this->batch()?->cancelled().
        $this->batch()?->progress();
    }
}

class ReportGuarded implements ShouldQueue
{
    use Batchable;

    /** @return list<object> */
    public function middleware(): array
    {
        return [new SkipIfBatchCancelled()];
    }

    public function handle(): void {}
}

final class ReportInherited extends ReportGuarded
{
    public function handle(): void {}
}

// @mago-expect analysis:laravel/eloquent/laravel-batchable-job-checks-cancellation
final class ReportUnguarded extends ReportGuarded
{
    public function middleware(): array
    {
        return [];
    }
}

final class ReportParent extends ReportGuarded
{
    public function middleware(): array
    {
        return [new RateLimited('reports'), ...parent::middleware()];
    }
}

final class ReportOwnMiddleware implements ShouldQueue
{
    use Batchable;

    /** @return list<object> */
    public function middleware(): array
    {
        return [new ReportMiddleware()];
    }

    public function handle(): void {}
}

final class ReportMiddleware {}

final class ReportHandedOver implements ShouldQueue
{
    use Batchable;

    public function handle(): void
    {
        reportWith($this);
    }
}

function reportWith(ReportHandedOver $report): void
{
    $report->batch()?->cancelled();
}

final class ReportVariable implements ShouldQueue
{
    use Batchable;

    public function handle(): void
    {
        $batch = $this->batch();
        if ($batch?->canceled()) {
            return;
        }
    }
}

final class ReportNotQueued
{
    use Batchable;

    public function handle(): void {}
}
