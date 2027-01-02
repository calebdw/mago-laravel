<?php

declare(strict_types=1);

namespace Corpus\Rules;

use Illuminate\Bus\Batch;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Bus\QueueingDispatcher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;

class Resize implements ShouldQueue
{
    use Queueable;
}

class Crop implements ShouldQueue
{
    use Queueable;
}

final class CropInBatch extends ReportGuarded {}

final class CropLater extends Crop
{
    use \Illuminate\Bus\Batchable;
}

final class Watermark extends ReportGuarded implements ShouldBeUnique
{
    public int $uniqueFor = 60;
}

/**
 * @param list<Resize> $resizes
 * @param list<Crop> $crops
 * @param list<ShouldQueue> $any
 * @param Collection<int, int> $ids
 * @param list<Watermark> $marks
 */
function batches(
    QueueingDispatcher $bus,
    Batch $batch,
    array $resizes,
    array $crops,
    array $any,
    Collection $ids,
    array $marks,
    Dispatcher $plain,
): void {
    Bus::batch([new ReportGuarded(), [new CropInBatch(), static fn(): int => 1]]);
    Bus::batch([Bus::batch([new CropInBatch()])]);
    Bus::batch($crops);
    Bus::batch($any);
    Bus::batch([]);
    Bus::bulk([new Resize()]);
    Bus::chain([new Resize(), Bus::batch([new CropInBatch()])]);
    $plain->dispatch(new Resize());
    dispatch(new Watermark());

    // @mago-expect analysis:laravel/eloquent/laravel-batched-job-is-batchable
    Bus::batch([new CropInBatch(), new Resize()]);
    // @mago-expect analysis:laravel/eloquent/laravel-batched-job-is-batchable
    Bus::batch([[new CropInBatch(), (new Resize())->onQueue('images')]]);
    // @mago-expect analysis:laravel/eloquent/laravel-batched-job-is-batchable
    Bus::batch($resizes);
    // @mago-expect analysis:laravel/eloquent/laravel-batched-job-is-batchable
    Bus::batch(['first' => new CropInBatch(), ...$resizes]);
    // @mago-expect analysis:laravel/eloquent/laravel-batched-job-is-batchable
    Bus::batch($ids->map(static fn(int $_): Resize => new Resize()));
    // @mago-expect analysis:laravel/eloquent/laravel-batched-job-is-batchable
    Bus::batch([])->add(new Resize());
    // @mago-expect analysis:laravel/eloquent/laravel-batched-job-is-batchable
    $bus->batch([new Resize()]);
    // @mago-expect analysis:laravel/eloquent/laravel-batched-job-is-batchable
    $batch->add([new Resize()]);

    // @mago-expect analysis:laravel/eloquent/laravel-batched-unique-job
    Bus::batch([[new CropInBatch(), new Watermark()]]);
    // @mago-expect analysis:laravel/eloquent/laravel-batched-unique-job
    Bus::batch($marks);
    // @mago-expect analysis:laravel/eloquent/laravel-batched-unique-job
    Bus::bulk([new Watermark()]);
    // @mago-expect analysis:laravel/eloquent/laravel-batched-unique-job
    Queue::bulk([new Watermark()]);
}
