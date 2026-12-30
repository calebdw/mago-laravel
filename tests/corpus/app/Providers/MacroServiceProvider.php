<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

final class MacroServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Builder::macro('active', function (): Builder {
            return $this->where('active', true);
        });
        if (defined('__MAGO_RUNNING__')) {
            Carbon::macro('onlyDuringAnalysis', static fn(): bool => true);
        }

        Carbon::macro('toShopDate', static fn(): string => 'today');
        Collection::macro('describe', fn(string $noun): string => $this->count() . ' ' . $noun);
        Http::macro('billing', static fn(): PendingRequest => Http::baseUrl('https://billing.test'));
        Request::macro('tenant', static fn(): ?int => null);
        Str::macro('shout', static fn(string $value, string $suffix = '!'): string => $value . $suffix);
    }
}
