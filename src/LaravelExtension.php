<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel;

use CalebDW\MagoLaravel\Analyzer\LaravelPlugin;
use CalebDW\MagoLaravel\Linter\LinterRules;
use CalebDW\MagoLaravel\Schema\Sql\SqlParserManager;
use CalebDW\MagoLaravel\Support\Application;
use Mago\Sdk\Extension;

use function getcwd;

final class LaravelExtension
{
    private const VERSION = '0.1.3';

    private function __construct() {}

    /**
     * @param string|null  $basePath             Where your application lives, if not in the working directory.
     * @param string|null  $bootstrapFile        The file that returns it, if not `bootstrap/app.php`.
     * @param list<string> $migrationDirectories Used instead of `database/migrations`, wildcards are fine.
     * @param list<string> $schemaDirectories    Used instead of `database/schema`, wildcards are fine.
     * @param string       $sqlParser            A `SqlParserManager::DRIVER_*` constant, picked for you by default.
     * @param bool         $forwardModelCalls    Understand `User::where()`, and not only `User::query()->where()`.
     * @param list<Rule>   $rules                Checks to turn on besides `Rule::defaults()`.
     */
    public static function create(
        ?string $basePath = null,
        ?string $bootstrapFile = null,
        array $migrationDirectories = [],
        array $schemaDirectories = [],
        string $sqlParser = SqlParserManager::DRIVER_AUTO,
        bool $forwardModelCalls = false,
        array $rules = [],
    ): Extension {
        return new Extension(
            identifier: 'calebdw/mago-laravel',
            name: 'Mago Laravel',
            version: self::VERSION,
            linterRules: LinterRules::all(),
            analyzerPlugins: [new LaravelPlugin(
                new Application($basePath ?? (string) getcwd(), $bootstrapFile),
                $migrationDirectories,
                $schemaDirectories,
                $sqlParser,
                $forwardModelCalls,
                [...Rule::defaults(), ...$rules],
            )],
        );
    }
}
