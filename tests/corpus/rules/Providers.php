<?php

declare(strict_types=1);

namespace Corpus\Rules;

use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;

final class EagerProvider extends ServiceProvider {}

abstract class LazyProvider extends ServiceProvider implements DeferrableProvider {}

// @mago-expect analysis:laravel/eloquent/laravel-deferred-provider-provides
final class SilentProvider extends ServiceProvider implements DeferrableProvider {}

// @mago-expect analysis:laravel/eloquent/laravel-deferred-provider-provides
final class SilentChildProvider extends LazyProvider {}

class PaymentProvider extends LazyProvider
{
    /** @return list<string> */
    public function provides(): array
    {
        return ['payments'];
    }
}

final class PaymentChildProvider extends PaymentProvider {}

final class EventProvider extends LazyProvider
{
    /** @return list<string> */
    public function when(): array
    {
        return ['payments.needed'];
    }
}
