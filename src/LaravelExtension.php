<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel;

use CalebDW\MagoLaravel\Analyzer\LaravelPlugin;
use Mago\Sdk\Extension;

final class LaravelExtension
{
    private const VERSION = '0.1.0';

    private function __construct() {}

    public static function create(): Extension
    {
        return new Extension(
            identifier: 'calebdw/mago-laravel',
            name: 'Mago Laravel',
            version: self::VERSION,
            analyzerPlugins: [new LaravelPlugin()],
        );
    }
}
