<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel;

use CalebDW\MagoLaravel\Analyzer\LaravelPlugin;
use CalebDW\MagoLaravel\Schema\Sql\SqlParserManager;
use CalebDW\MagoLaravel\Support\Application;
use Mago\Sdk\Extension;

use function getcwd;

final class LaravelExtension
{
    private const VERSION = '0.1.0';

    private function __construct() {}

    /**
     * @param string|null  $basePath             The application root, the working directory by default.
     * @param string|null  $bootstrapFile        Returns the application, `bootstrap/app.php` by default.
     * @param list<string> $migrationDirectories `database/migrations` by default, globs are expanded.
     * @param list<string> $schemaDirectories    `database/schema` by default, globs are expanded.
     * @param string       $sqlParser            One of the `SqlParserManager::DRIVER_*` constants.
     */
    public static function create(
        ?string $basePath = null,
        ?string $bootstrapFile = null,
        array $migrationDirectories = [],
        array $schemaDirectories = [],
        string $sqlParser = SqlParserManager::DRIVER_AUTO,
    ): Extension {
        return new Extension(
            identifier: 'calebdw/mago-laravel',
            name: 'Mago Laravel',
            version: self::VERSION,
            analyzerPlugins: [new LaravelPlugin(
                new Application($basePath ?? (string) getcwd(), $bootstrapFile),
                $migrationDirectories,
                $schemaDirectories,
                $sqlParser,
            )],
        );
    }
}
