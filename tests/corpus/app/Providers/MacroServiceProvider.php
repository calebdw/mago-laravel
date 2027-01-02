<?php

declare(strict_types=1);

namespace App\Providers;

use App\ReportConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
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

        Blueprint::macro('signedOff', function (string $prefix, bool $withNote = false): void {
            $this->timestampTz($prefix . '_at')->nullable();
            $this->unsignedInteger($prefix . '_by');
            if ($withNote) {
                $this->string($prefix . '_note');
            }
        });
        Date::use(CarbonImmutable::class);
        Connection::resolverFor('sqlite', static fn(mixed ...$arguments): ReportConnection => new ReportConnection(
            ...$arguments,
        ));
        Carbon::macro('toShopDate', static fn(): string => 'today');
        Collection::macro('describe', fn(string $noun): string => $this->count() . ' ' . $noun);
        Http::macro('billing', static fn(): PendingRequest => Http::baseUrl('https://billing.test'));
        Request::macro('tenant', static fn(): ?int => null);
        Str::macro('shout', static fn(string $value, string $suffix = '!'): string => $value . $suffix);
    }
}
