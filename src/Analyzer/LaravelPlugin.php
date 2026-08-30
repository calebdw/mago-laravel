<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer;

use CalebDW\MagoLaravel\Analyzer\Hooks\LaravelStubs;
use CalebDW\MagoLaravel\Analyzer\Providers\EloquentAccessorPropertyProvider;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;

final class LaravelPlugin implements Plugin
{
    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition(
            identifier: 'laravel/eloquent',
            name: 'Laravel Eloquent',
            description: 'Understands Laravel Eloquent model conventions.',
        );
    }

    public function register(PluginRegistry $registry): void
    {
        $registry->registerInitializationHook(new LaravelStubs());
        $registry->registerPropertyTypeProvider(new EloquentAccessorPropertyProvider());
    }
}
