<?php

declare(strict_types=1);

namespace Corpus\Rules;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Config\Repository as RepositoryContract;
use Illuminate\Support\Facades\Config;

function configAccessors(Repository $config, RepositoryContract $contract, string $key, bool $flag): void
{
    Config::string('services.billing.key');
    Config::integer('services.billing.retries');
    Config::boolean('services.billing.sandbox');
    Config::array('services.billing');
    Config::collection('services.regions');
    Config::string('services.billing.webhook');
    Config::string('services.missing', 'fallback');
    Config::get('services.billing.key');
    Config::string($key);
    $config->string('services.billing.key');
    config()->string('services.billing.key');

    // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
    Config::string('services.billing.retries');
    // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
    Config::string('services.billing.sandbox', 'fallback');
    // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
    Config::integer('services.billing.key');
    // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
    Config::float('services.billing.retries');
    // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
    Config::boolean(default: false, key: 'services.billing');
    // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
    Config::array('services.billing.key');
    // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
    Config::collection('services.billing.key');
    // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
    Config::string($flag ? 'services.billing.key' : 'services.billing');
    // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
    $config->integer('services.billing.key');
    // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
    config()->boolean('services.billing.key');
    if ($contract instanceof Repository) {
        // @mago-expect analysis:laravel/eloquent/laravel-config-accessor
        $contract->float('services.billing.key');
    }
}
