<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer;

use CalebDW\MagoLaravel\Analyzer\Filters\ModelPropertyTypeFilter;
use CalebDW\MagoLaravel\Analyzer\Hooks\BootApplication;
use CalebDW\MagoLaravel\Analyzer\Hooks\ForwardModelCalls;
use CalebDW\MagoLaravel\Analyzer\Providers\ArtisanCommandProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\BuilderCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CollectionCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ModelCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ModelPropertyProvider;
use CalebDW\MagoLaravel\Schema\MigrationFileParser;
use CalebDW\MagoLaravel\Schema\ModelSchema;
use CalebDW\MagoLaravel\Schema\SchemaDumpParser;
use CalebDW\MagoLaravel\Schema\Sql\SqlParserManager;
use CalebDW\MagoLaravel\Schema\Type\PostgresDataTypeToPhpTypeConverter;
use CalebDW\MagoLaravel\Schema\Type\SqlDataTypeToPhpTypeConverter;
use CalebDW\MagoLaravel\Support\Application;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\DeclaredReturnType;
use CalebDW\MagoLaravel\Support\FileHelper;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use CalebDW\MagoLaravel\Support\ModelCastHelper;
use CalebDW\MagoLaravel\Support\ModelHelper;
use CalebDW\MagoLaravel\Support\ModelPropertyHelper;
use CalebDW\MagoLaravel\Support\ModelRelationHelper;
use CalebDW\MagoLaravel\Support\SqlSchemaHelper;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use PhpParser\ParserFactory;

final class LaravelPlugin implements Plugin
{
    /**
     * @param list<string> $migrationDirectories
     * @param list<string> $schemaDirectories
     */
    public function __construct(
        private readonly Application $application,
        private readonly array $migrationDirectories = [],
        private readonly array $schemaDirectories = [],
        private readonly string $sqlParser = SqlParserManager::DRIVER_AUTO,
    ) {}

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
        $modelHelper = new ModelHelper($this->application);
        $builderHelper = new ModelBuilderHelper($modelHelper);

        $registry->registerInitializationHook(new BootApplication($this->application));
        $registry->registerInitializationHook(new ForwardModelCalls($this->application));
        $registry->registerPropertyTypeProvider(
            new ModelPropertyProvider(
                new ModelPropertyHelper($modelHelper, $this->createSchema($modelHelper), new ModelCastHelper()),
                new ModelRelationHelper($builderHelper),
            ),
        );
        $registry->enableProviderMemoization();

        $calls = new BuilderCallHelper($builderHelper);
        $declaredReturnType = new DeclaredReturnType($builderHelper);
        $registry->registerIssueFilterHook(new ModelPropertyTypeFilter());
        $registry->registerMethodReturnTypeProvider(new ArtisanCommandProvider());
        $registry->registerMethodReturnTypeProvider(new BuilderCallProvider($calls));
        $registry->registerMethodReturnTypeProvider(new ModelCallProvider($calls, $builderHelper, $declaredReturnType));
        $registry->registerMethodReturnTypeProvider(new CollectionCallProvider(
            $calls,
            $builderHelper,
            $declaredReturnType,
        ));
    }

    private function createSchema(ModelHelper $modelHelper): ModelSchema
    {
        $fileHelper = new FileHelper($this->application->basePath);
        $sqlSchemaHelper = new SqlSchemaHelper(
            new SqlParserManager($this->sqlParser),
            new SqlDataTypeToPhpTypeConverter(),
            new PostgresDataTypeToPhpTypeConverter(),
            $this->application,
        );

        return new ModelSchema(
            new SchemaDumpParser(
                $this->schemaDirectories,
                $fileHelper,
                $sqlSchemaHelper,
                true,
                $this->application->basePath,
            ),
            new MigrationFileParser(
                (new ParserFactory())->createForNewestSupportedVersion(),
                $this->migrationDirectories,
                $fileHelper,
                true,
                $modelHelper,
                $sqlSchemaHelper,
                $this->application->basePath,
            ),
            $this->application,
        );
    }
}
