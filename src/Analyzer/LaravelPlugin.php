<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer;

use CalebDW\MagoLaravel\Analyzer\Filters\CollectionItemFilter;
use CalebDW\MagoLaravel\Analyzer\Filters\CollectionListFilter;
use CalebDW\MagoLaravel\Analyzer\Filters\CustomTypeFilter;
use CalebDW\MagoLaravel\Analyzer\Filters\MagicStaticCallFilter;
use CalebDW\MagoLaravel\Analyzer\Filters\ModelCounterFilter;
use CalebDW\MagoLaravel\Analyzer\Filters\PropertyTypeFilter;
use CalebDW\MagoLaravel\Analyzer\Filters\ResolvingClosureFilter;
use CalebDW\MagoLaravel\Analyzer\Filters\ResourceOverrideFilter;
use CalebDW\MagoLaravel\Analyzer\Filters\TraitMemberFilter;
use CalebDW\MagoLaravel\Analyzer\Filters\UnusedMethodFilter;
use CalebDW\MagoLaravel\Analyzer\Hooks\AddStubs;
use CalebDW\MagoLaravel\Analyzer\Hooks\BootApplication;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportAuthInRequestScope;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportBatchedJobs;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportCollectionCalls;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportCollectionConditions;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportConfigAccessors;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportDeferredProviders;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportDispatchArguments;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportForwardedModelCalls;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportFunctionCalls;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportJobDefinitions;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportMissingFactoryTypes;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportMissingRelations;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportMissingTranslationCalls;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportMissingTranslations;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportModelDefinitions;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportModelMake;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportModelMethodVisibility;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportOctaneBindings;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportQueryShorthands;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportTransactionDispatches;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportUndefinedCommandInput;
use CalebDW\MagoLaravel\Analyzer\Hooks\ReportUndefinedConfigNames;
use CalebDW\MagoLaravel\Analyzer\Providers\ArrProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ArtisanCommandProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\AuthFunctionProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\AuthMethodProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\BuilderCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CollectionCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CollectionFilterProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CollectionGroupProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CollectionProxyCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CollectionProxyPropertyProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CollectionResultProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CollectProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CommandInputProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ConfigFunctionProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ConfigMethodProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ConnectionBuilderProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ContainerFunctionProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ContainerMethodProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ContainerPropertyProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CustomFunctionProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\CustomTypeProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\DataGetProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\DateFunctionProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\DateMethodProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\DelegatedCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\DynamicRelationProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\EagerLoadProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\FacadeCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\FactoryCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\FactoryProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\FactoryResultProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\FindProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\FormRequestProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\HttpClientProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\LivewirePropertyProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\MacroProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\MacroRegistrationProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\MagicCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ManagerDriverProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ModelAggregateProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ModelArrayProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ModelAttributeProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ModelCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ModelCounterProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ModelPropertyProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ModelResourceProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ModelSerializationProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\NovaActionProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\OneOfManyProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\PivotProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\PivotResultProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\PlainRelationProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\PluckProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\RelationClosureProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\RequestPropertyProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ResourceClosureProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ResourcePropertyProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ResponseFunctionProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ScopeMacroProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ThrowUnlessProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\TranslationFunctionProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\TranslationMethodProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ValidateAssertionProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ValidateCallProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ValidatedInputPropertyProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ValidatedInputProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ValidatorFunctionProvider;
use CalebDW\MagoLaravel\Analyzer\Providers\ValidatorProvider;
use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Schema\MigrationFileParser;
use CalebDW\MagoLaravel\Schema\ModelSchema;
use CalebDW\MagoLaravel\Schema\SchemaDumpParser;
use CalebDW\MagoLaravel\Schema\Sql\SqlParserManager;
use CalebDW\MagoLaravel\Schema\Type\PostgresDataTypeToPhpTypeConverter;
use CalebDW\MagoLaravel\Schema\Type\SqlDataTypeToPhpTypeConverter;
use CalebDW\MagoLaravel\Support\AfterCommitHelper;
use CalebDW\MagoLaravel\Support\Application;
use CalebDW\MagoLaravel\Support\AuthHelper;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\CallReceiverHelper;
use CalebDW\MagoLaravel\Support\CancellationHelper;
use CalebDW\MagoLaravel\Support\ClosureKeyReader;
use CalebDW\MagoLaravel\Support\CollectionProxyHelper;
use CalebDW\MagoLaravel\Support\ColumnHelper;
use CalebDW\MagoLaravel\Support\CommandHelper;
use CalebDW\MagoLaravel\Support\ConfigHelper;
use CalebDW\MagoLaravel\Support\ContainerHelper;
use CalebDW\MagoLaravel\Support\CustomSignatureHelper;
use CalebDW\MagoLaravel\Support\CustomTypeHelper;
use CalebDW\MagoLaravel\Support\CustomTypeReader;
use CalebDW\MagoLaravel\Support\DeclaredReturnType;
use CalebDW\MagoLaravel\Support\DelegateHelper;
use CalebDW\MagoLaravel\Support\DynamicRelationHelper;
use CalebDW\MagoLaravel\Support\DynamicWhereHelper;
use CalebDW\MagoLaravel\Support\ExtendsHelper;
use CalebDW\MagoLaravel\Support\FactoryHelper;
use CalebDW\MagoLaravel\Support\FetchHelper;
use CalebDW\MagoLaravel\Support\FileHelper;
use CalebDW\MagoLaravel\Support\ListReader;
use CalebDW\MagoLaravel\Support\LoadedModelHelper;
use CalebDW\MagoLaravel\Support\MacroHelper;
use CalebDW\MagoLaravel\Support\ManagerHelper;
use CalebDW\MagoLaravel\Support\MethodHelper;
use CalebDW\MagoLaravel\Support\MethodTextReader;
use CalebDW\MagoLaravel\Support\MissingRelationHelper;
use CalebDW\MagoLaravel\Support\MissingTranslationHelper;
use CalebDW\MagoLaravel\Support\ModelArrayHelper;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use CalebDW\MagoLaravel\Support\ModelCastHelper;
use CalebDW\MagoLaravel\Support\ModelHelper;
use CalebDW\MagoLaravel\Support\ModelPropertyHelper;
use CalebDW\MagoLaravel\Support\ModelPropertyResolver;
use CalebDW\MagoLaravel\Support\ModelRelationHelper;
use CalebDW\MagoLaravel\Support\ModelResourceHelper;
use CalebDW\MagoLaravel\Support\PathHelper;
use CalebDW\MagoLaravel\Support\PlainRelationHelper;
use CalebDW\MagoLaravel\Support\ReflectionTypeHelper;
use CalebDW\MagoLaravel\Support\RelationQueryHelper;
use CalebDW\MagoLaravel\Support\RelationResultHelper;
use CalebDW\MagoLaravel\Support\RelationTypeHelper;
use CalebDW\MagoLaravel\Support\ResourceHelper;
use CalebDW\MagoLaravel\Support\RowHelper;
use CalebDW\MagoLaravel\Support\ScopeMacroHelper;
use CalebDW\MagoLaravel\Support\ShapeHelper;
use CalebDW\MagoLaravel\Support\SourceReader;
use CalebDW\MagoLaravel\Support\SqlSchemaHelper;
use CalebDW\MagoLaravel\Support\StoredTypeHelper;
use CalebDW\MagoLaravel\Support\TraitMemberHelper;
use CalebDW\MagoLaravel\Support\TranslationHelper;
use CalebDW\MagoLaravel\Support\ValidationHelper;
use CalebDW\MagoLaravel\Validation\ExpressionReader;
use CalebDW\MagoLaravel\Validation\FieldFactory;
use CalebDW\MagoLaravel\Validation\RuleBranches;
use CalebDW\MagoLaravel\Validation\RuleBuilders;
use CalebDW\MagoLaravel\Validation\RuleParser;
use CalebDW\MagoLaravel\Validation\RulesReader;
use CalebDW\MagoLaravel\Validation\ShapeBuilder;
use CalebDW\MagoLaravel\Validation\TypeRulesReader;
use CalebDW\MagoLaravel\Validation\ValueTypes;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use PhpParser\ParserFactory;

final class LaravelPlugin implements Plugin
{
    /**
     * @param list<string> $migrationDirectories
     * @param list<string> $schemaDirectories
     * @param list<Rule> $rules
     */
    public function __construct(
        private readonly Application $application,
        private readonly array $migrationDirectories = [],
        private readonly array $schemaDirectories = [],
        private readonly string $sqlParser = SqlParserManager::DRIVER_AUTO,
        private readonly bool $forwardModelCalls = false,
        private readonly array $rules = [],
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
        $extends = new ExtendsHelper();
        $builderHelper = new ModelBuilderHelper($modelHelper, $extends);

        $registry->registerInitializationHook(new BootApplication($this->application));
        $registry->registerInitializationHook(new AddStubs($this->application, $this->forwardModelCalls));
        $relationTypes = new RelationTypeHelper();
        $dynamicRelations = new DynamicRelationHelper($modelHelper, $relationTypes);
        $plainRelations = new PlainRelationHelper($modelHelper, $relationTypes);
        $registry->registerMethodReturnTypeProvider(new DynamicRelationProvider($dynamicRelations));
        $registry->registerMethodReturnTypeProvider(new PlainRelationProvider($plainRelations));
        $results = new RelationResultHelper($builderHelper);
        $relations = new ModelRelationHelper($results, $dynamicRelations, $plainRelations);
        $schema = $this->createSchema($modelHelper);
        $propertyHelper = new ModelPropertyHelper($modelHelper, $schema, new ModelCastHelper());
        $properties = new ModelPropertyResolver($propertyHelper, $relations);
        $registry->registerPropertyTypeProvider(new ModelPropertyProvider($properties));
        $registry->enableProviderMemoization();

        $methods = new MethodHelper($builderHelper);
        $calls = new BuilderCallHelper($builderHelper, $methods, new DynamicWhereHelper($modelHelper, $schema));
        $declaredReturnType = new DeclaredReturnType($builderHelper);
        $factories = new FactoryHelper();
        $this->registerCustomTypes(
            $registry,
            new CustomTypeHelper($builderHelper, $factories, $relations),
            $declaredReturnType,
            $methods,
        );
        $macros = new MacroHelper($this->application, $builderHelper, $this->forwardModelCalls);
        $registry->registerMethodReturnTypeProvider(new MacroRegistrationProvider($macros));
        $this->registerFilters($registry, $calls, $macros, $properties);
        $columns = new ColumnHelper(new RowHelper($properties));
        // `$request->validate()` is a macro as well, and it can only say `array`.
        $this->registerValidation($registry, $columns);
        // Laravel looks for a macro before it looks for a scope.
        $registry->registerMethodReturnTypeProvider(
            new MacroProvider($macros, new ReflectionTypeHelper(), $builderHelper),
        );
        $registry->registerMethodReturnTypeProvider(new ModelCounterProvider($methods));
        $registry->registerMethodReturnTypeProvider(new ConnectionBuilderProvider($this->application, $methods));
        $registry->registerMethodReturnTypeProvider(new HttpClientProvider($methods));
        $registry->registerMethodReturnTypeProvider(new MagicCallProvider());
        $registry->registerMethodReturnTypeProvider(new NovaActionProvider());
        $registry->registerFunctionReturnTypeProvider(new ResponseFunctionProvider());
        $registry->registerFunctionReturnTypeProvider(new ThrowUnlessProvider());
        $registry->registerMethodReturnTypeProvider(new ManagerDriverProvider(new ManagerHelper($this->application)));
        $delegates = new DelegateHelper($this->application);
        $registry->registerMethodReturnTypeProvider(new DelegatedCallProvider($delegates, $methods));
        $registry->registerMethodReturnTypeProvider(new FacadeCallProvider($delegates));
        $stored = new StoredTypeHelper($modelHelper, $propertyHelper);
        $registry->registerMethodReturnTypeProvider(new ModelAttributeProvider($columns, $modelHelper, $stored));
        $registry->registerMethodReturnTypeProvider(new ModelAggregateProvider($calls, $stored));
        $registry->registerMethodReturnTypeProvider(new PivotResultProvider($results, $builderHelper));
        $this->registerBuilderCalls($registry, $calls, $modelHelper);
        $registry->registerMethodReturnTypeProvider(new FindProvider($calls));
        $registry->registerMethodReturnTypeProvider(new PivotProvider());
        $queries = new RelationQueryHelper($builderHelper, $relations);
        $registry->registerMethodReturnTypeProvider(new RelationClosureProvider($calls, $queries));
        $registry->registerMethodReturnTypeProvider(
            new EagerLoadProvider(
                new LoadedModelHelper($calls),
                $queries,
                new ClosureKeyReader((new ParserFactory())->createForNewestSupportedVersion()),
            ),
        );
        $registry->registerMethodReturnTypeProvider(new FactoryProvider($factories));
        $registry->registerMethodReturnTypeProvider(new FactoryCallProvider());
        $registry->registerMethodReturnTypeProvider(new FactoryResultProvider($builderHelper, $extends));
        $registry->registerMethodReturnTypeProvider(new ModelSerializationProvider(new ModelArrayHelper(
            $modelHelper,
            $propertyHelper,
        )));
        $this->registerResources($registry, $columns, $modelHelper, $properties, new ResourceHelper($extends));
        $registry->registerMethodReturnTypeProvider(new OneOfManyProvider($builderHelper));

        $registry->registerMethodReturnTypeProvider(
            new ModelCallProvider($calls, $builderHelper, $declaredReturnType, $this->forwardModelCalls),
        );
        $registry->registerMethodReturnTypeProvider(new CollectionCallProvider(
            $calls,
            $builderHelper,
            $declaredReturnType,
        ));
        $this->registerCollections($registry, $columns, $calls, $methods);
        $this->registerApplication($registry);

        $this->registerModelRules(
            new RuleRegistrar($registry, $this->rules),
            $calls,
            $builderHelper,
            $macros,
            $modelHelper,
            $propertyHelper,
            $relations,
        );
    }

    private function registerBuilderCalls(PluginRegistry $registry, BuilderCallHelper $calls, ModelHelper $models): void
    {
        $registry->registerMethodReturnTypeProvider(new BuilderCallProvider($calls, $this->forwardModelCalls));
        $registry->registerMethodReturnTypeProvider(
            new ScopeMacroProvider(
                $calls,
                new ScopeMacroHelper($models),
                new ReflectionTypeHelper(),
                $this->forwardModelCalls,
            ),
        );
    }

    private function registerFilters(
        PluginRegistry $registry,
        BuilderCallHelper $calls,
        MacroHelper $macros,
        ModelPropertyResolver $properties,
    ): void {
        $registry->registerIssueFilterHook(new TraitMemberFilter(
            new TraitMemberHelper($calls, $macros, $properties, $this->forwardModelCalls),
        ));
        $registry->registerIssueFilterHook(new CollectionListFilter(new ListReader(
            new SourceReader((new ParserFactory())->createForNewestSupportedVersion()),
        )));
        $registry->registerIssueFilterHook(new ModelCounterFilter());
        $registry->registerIssueFilterHook(new PropertyTypeFilter());
        $registry->registerIssueFilterHook(new CollectionItemFilter());
        $registry->registerIssueFilterHook(new ResolvingClosureFilter());
        $registry->registerIssueFilterHook(new ResourceOverrideFilter());
        $registry->registerIssueFilterHook(new MagicStaticCallFilter());
        $registry->registerIssueFilterHook(new UnusedMethodFilter());
    }

    private function registerResources(
        PluginRegistry $registry,
        ColumnHelper $columns,
        ModelHelper $modelHelper,
        ModelPropertyResolver $properties,
        ResourceHelper $resources,
    ): void {
        $registry->registerMethodReturnTypeProvider(new ModelArrayProvider($columns, $resources));
        $registry->registerMethodReturnTypeProvider(new ModelResourceProvider(new ModelResourceHelper($modelHelper)));
        $registry->registerPropertyTypeProvider(new ResourcePropertyProvider($properties, $resources));
        $registry->registerMethodReturnTypeProvider(new ResourceClosureProvider($resources, $properties));
    }

    private function registerModelRules(
        RuleRegistrar $rules,
        BuilderCallHelper $calls,
        ModelBuilderHelper $builderHelper,
        MacroHelper $macros,
        ModelHelper $modelHelper,
        ModelPropertyHelper $propertyHelper,
        ModelRelationHelper $relations,
    ): void {
        $receivers = new CallReceiverHelper();
        $missing = new MissingRelationHelper($relations, $modelHelper);
        $rules->register(
            new ReportForwardedModelCalls($receivers, $calls, $builderHelper, $macros, $this->rules),
            Rule::ModelForwardingToBuilder,
            Rule::ModelStaticForwardingToBuilder,
        );
        $rules->register(
            new ReportMissingRelations($receivers, new LoadedModelHelper($calls), $missing),
            Rule::RelationExistence,
        );
        $rules->register(
            new ReportModelDefinitions($modelHelper, $propertyHelper, $missing, $this->rules),
            Rule::RelationExistence,
            Rule::ModelAppends,
        );
        $rules->register(
            new ReportCollectionCalls(new FetchHelper($propertyHelper), $this->rules),
            Rule::UnnecessaryCollectionCall,
            Rule::UnnecessaryToArray,
        );
        $rules->register(new ReportModelMake($receivers), Rule::ModelMake);
        $rules->register(
            new ReportCollectionConditions($this->rules),
            Rule::CollectionCountComparison,
            Rule::NegatedCollectionCall,
        );
        foreach ([Rule::WhereNullComparison, Rule::WhereIlikeComparison, Rule::OrderByCreatedAt] as $rule) {
            $rules->register(new ReportQueryShorthands($receivers, $calls, $builderHelper, $modelHelper, $rule), $rule);
        }
        $rules->register(new ReportMissingFactoryTypes(new FactoryHelper()), Rule::MissingFactoryType);
        $rules->register(new ReportModelMethodVisibility(), Rule::ModelMethodVisibility);
        $this->registerApplicationRules($rules, $receivers);
    }

    /** What is not about models. */
    private function registerApplicationRules(RuleRegistrar $rules, CallReceiverHelper $receivers): void
    {
        $rules->register(
            new ReportFunctionCalls($this->application, $this->rules),
            Rule::EnvCallOutsideConfig,
            Rule::UselessConstruct,
        );
        $rules->register(new ReportUndefinedConfigNames($receivers, $this->application), Rule::UndefinedConfigName);
        $rules->register(
            new ReportUndefinedCommandInput($receivers, new CommandHelper($this->application)),
            Rule::UndefinedCommandInput,
        );
        $rules->register(new ReportDispatchArguments($receivers), Rule::DispatchArguments);
        $rules->register(new ReportConfigAccessors($this->application), Rule::ConfigAccessor);
        $rules->register(new ReportAuthInRequestScope(), Rule::AuthInRequestScope);
        $rules->register(new ReportOctaneBindings(), Rule::OctaneCompatibility);
        $rules->register(new ReportDeferredProviders(), Rule::DeferredProviderProvides);
        $translations = new MissingTranslationHelper($this->application);
        $rules->register(new ReportMissingTranslations($translations), Rule::MissingTranslation);
        $rules->register(new ReportMissingTranslationCalls($translations), Rule::MissingTranslation);
        $this->registerQueueRules($rules);
    }

    private function registerQueueRules(RuleRegistrar $rules): void
    {
        $methods = new MethodTextReader($this->application);
        $rules->register(
            new ReportJobDefinitions(new CancellationHelper($methods), $this->rules),
            Rule::UniqueJobUniqueId,
            Rule::UniqueJobUniqueFor,
            Rule::JobSerializesModels,
            Rule::BatchableJobChecksCancellation,
        );
        $rules->register(new ReportBatchedJobs($this->rules), Rule::BatchedJobIsBatchable, Rule::BatchedUniqueJob);
        $rules->register(
            new ReportTransactionDispatches(new AfterCommitHelper($this->application, $methods)),
            Rule::DispatchInTransactionAfterCommit,
        );
    }

    private function registerCustomTypes(
        PluginRegistry $registry,
        CustomTypeHelper $types,
        DeclaredReturnType $declaredReturnType,
        MethodHelper $methods,
    ): void {
        $registry->registerIssueFilterHook(new CustomTypeFilter());
        $reader = new CustomTypeReader((new ParserFactory())->createForNewestSupportedVersion());
        $signatures = new CustomSignatureHelper($types);
        $targets = $reader->getMethods();
        if ($targets !== []) {
            $registry->registerMethodReturnTypeProvider(
                new CustomTypeProvider($targets, $types, $signatures, $declaredReturnType, $methods),
            );
        }

        $functions = $reader->getFunctions();
        if ($functions !== []) {
            $registry->registerFunctionReturnTypeProvider(
                new CustomFunctionProvider($functions, $types, $signatures, $declaredReturnType),
            );
        }
    }

    private function registerCollections(
        PluginRegistry $registry,
        ColumnHelper $columns,
        BuilderCallHelper $calls,
        MethodHelper $methods,
    ): void {
        $proxies = new CollectionProxyHelper();
        $registry->registerMethodReturnTypeProvider(new PluckProvider($calls, $columns));
        $registry->registerMethodReturnTypeProvider(new CollectionFilterProvider());
        $shapes = new ShapeHelper($columns);
        $paths = new PathHelper($columns);
        $registry->registerMethodReturnTypeProvider(new CollectionGroupProvider($columns));
        $registry->registerMethodReturnTypeProvider(new CollectionResultProvider($columns, $shapes));
        $registry->registerMethodReturnTypeProvider(new ArrProvider($columns, $shapes, $paths));
        $registry->registerFunctionReturnTypeProvider(new DataGetProvider($paths));
        $registry->registerPropertyTypeProvider(new CollectionProxyPropertyProvider($proxies, $columns));
        $registry->registerMethodReturnTypeProvider(new CollectionProxyCallProvider($proxies, $methods));
    }

    private function registerValidation(PluginRegistry $registry, ColumnHelper $columns): void
    {
        $expressions = new ExpressionReader();
        $fields = new FieldFactory($this->application, new ValueTypes());
        $validation = new ValidationHelper(
            new RulesReader(
                (new ParserFactory())->createForNewestSupportedVersion(),
                $expressions,
                new RuleParser($expressions, new RuleBuilders($expressions), new RuleBranches($expressions)),
                $fields,
            ),
            new TypeRulesReader($fields),
            new ShapeBuilder(),
        );
        $registry->registerFunctionReturnTypeProvider(new ValidatorFunctionProvider($validation));
        $registry->registerMethodReturnTypeProvider(new ValidateCallProvider($validation));
        $registry->registerMethodAssertionProvider(new ValidateAssertionProvider($validation));
        $registry->registerMethodReturnTypeProvider(new ValidatorProvider($validation));
        $registry->registerPropertyTypeProvider(new RequestPropertyProvider($validation));
        $registry->registerMethodReturnTypeProvider(new FormRequestProvider($validation, $columns));
        $registry->registerMethodReturnTypeProvider(new ValidatedInputProvider($validation, $columns));
        $registry->registerPropertyTypeProvider(new ValidatedInputPropertyProvider($columns));
    }

    /** What is not about models. */
    private function registerApplication(PluginRegistry $registry): void
    {
        $registry->registerMethodReturnTypeProvider(new ArtisanCommandProvider());
        $registry->registerPropertyTypeProvider(new LivewirePropertyProvider());
        $registry->registerFunctionReturnTypeProvider(new DateFunctionProvider());
        $registry->registerMethodReturnTypeProvider(new DateMethodProvider());
        $container = new ContainerHelper($this->application);
        $registry->registerFunctionReturnTypeProvider(new ContainerFunctionProvider($container));
        $registry->registerMethodReturnTypeProvider(new ContainerMethodProvider($container));
        $registry->registerPropertyTypeProvider(new ContainerPropertyProvider($container));
        $registry->registerMethodReturnTypeProvider(new CommandInputProvider(new CommandHelper($this->application)));

        $config = new ConfigHelper($this->application);
        $registry->registerFunctionReturnTypeProvider(new ConfigFunctionProvider($config));
        $registry->registerFunctionReturnTypeProvider(new CollectProvider());
        $translations = new TranslationHelper($this->application);
        $registry->registerFunctionReturnTypeProvider(new TranslationFunctionProvider($translations));
        $registry->registerMethodReturnTypeProvider(new TranslationMethodProvider($translations));
        $registry->registerMethodReturnTypeProvider(new ConfigMethodProvider($config));

        $auth = new AuthHelper($this->application);
        $registry->registerFunctionReturnTypeProvider(new AuthFunctionProvider($auth));
        $registry->registerMethodReturnTypeProvider(new AuthMethodProvider($auth));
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
