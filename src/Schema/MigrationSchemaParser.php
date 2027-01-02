<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Schema;

use CalebDW\MagoLaravel\Schema\Sql\SqlParserFailure;
use CalebDW\MagoLaravel\Schema\Sql\SqlParserNotAvailable;
use CalebDW\MagoLaravel\Support\ModelHelper;
use CalebDW\MagoLaravel\Support\SqlSchemaHelper;
use Exception;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpParser\ConstExprEvaluator;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;
use ReflectionClass;

use function array_key_exists;
use function array_merge;
use function array_pop;
use function class_exists;
use function count;
use function end;
use function enum_exists;
use function in_array;
use function interface_exists;
use function is_a;
use function is_string;
use function rescue;
use function stripos;
use function strtolower;

/** @see https://github.com/psalm/laravel-psalm-plugin/blob/master/src/SchemaAggregator.php */
final class MigrationSchemaParser
{
    /**
     * Blueprint methods whose first argument is a model rather than a column,
     * with the column derived from it the way Model::getForeignKey() does.
     */
    private const array MODEL_KEYED_METHODS = [
        'foreignIdFor',
        'foreignUuidFor',
        'foreignUlidFor',
        'dropForeignIdFor',
        'dropConstrainedForeignIdFor',
    ];

    /**
     * Blueprint methods with an `unsigned` prefixed counterpart, which a
     * chained `unsigned()` turns them into.
     *
     * A YEAR column has no unsigned form, so `year()` is not one of them.
     */
    private const array UNSIGNABLE_METHODS = [
        'biginteger',
        'integer',
        'mediuminteger',
        'smallinteger',
        'tinyinteger',
    ];

    /** @var list<Connection> */
    private array $connectionStack = [];

    private NodeFinder $nodeFinder;

    /** @var array<string, bool> */
    private array $schemaFacades = [];

    public function __construct(
        private ModelSchema $modelSchema,
        private ModelHelper $modelHelper,
        private SqlSchemaHelper $sqlSchemaHelper,
    ) {
        $this->nodeFinder = new NodeFinder();
    }

    /**
     * Is the given class name the Schema facade?
     *
     * Migrations reference the facade on nearly every statement, so the
     * subtype check is remembered per class name rather than repeated.
     */
    private function isSchemaFacade(Name $class): bool
    {
        $className = $class->toCodeString();

        if ($className === Schema::class || $className === '\Schema') {
            return true;
        }

        return $this->schemaFacades[$className] ??= is_a($className, Schema::class, true);
    }

    /** @param  array<int, Stmt> $stmts */
    public function addStatements(array $stmts): void
    {
        foreach ($this->nodeFinder->findInstanceOf($stmts, Class_::class) as $stmt) {
            $this->addClassStatements($stmt->stmts);
        }
    }

    /** @param  array<int, Stmt> $stmts */
    private function addClassStatements(array $stmts): void
    {
        $connectionName = null;

        foreach ($this->nodeFinder->findInstanceOf($stmts, Property::class) as $method) {
            if ($method->props[0]->name->name !== 'connection') {
                continue;
            }

            if ($method->props[0]->default instanceof String_) {
                $connectionName = $method->props[0]->default->value;

                break;
            }
        }

        $this->connectionStack[] = $this->modelSchema->getOrCreateConnection($connectionName);

        foreach ($stmts as $stmt) {
            if (!$stmt instanceof ClassMethod || $stmt->name->name === 'down' || !$stmt->stmts) {
                continue;
            }

            $this->addUpMethodStatements($stmt->stmts);
        }

        array_pop($this->connectionStack);
    }

    /** @param  Stmt[] $stmts */
    private function addUpMethodStatements(array $stmts): void
    {
        $schemaVariables = [];

        foreach ($this->nodeFinder->findInstanceOf($stmts, Expression::class) as $stmt) {
            $connection = null;

            if (
                $stmt->expr instanceof Assign
                && $stmt->expr->var instanceof Variable
                && is_string($stmt->expr->var->name)
            ) {
                $variable = $stmt->expr->var->name;
                unset($schemaVariables[$variable]);

                if ($stmt->expr->expr instanceof StaticCall && $this->isSchemaConnectionCall($stmt->expr->expr)) {
                    $schemaVariables[$variable] = $this->getConnectionName($stmt->expr->expr);
                }

                continue;
            }

            if (
                $stmt->expr instanceof MethodCall
                && $stmt->expr->var instanceof StaticCall
                && $stmt->expr->var->class instanceof Name
                && $stmt->expr->var->name instanceof Identifier
                && in_array($stmt->expr->var->name->name, ['connection', 'setConnection'], strict: true)
                && $this->isSchemaFacade($stmt->expr->var->class)
            ) {
                $statement = $stmt->expr;
                $args = $stmt->expr->var->getArgs();
                if (count($args) > 0) {
                    $connectionArg = $args[0]->value;
                    if ($connectionArg instanceof String_) {
                        $connection = $connectionArg->value;
                    }
                }
            } elseif (
                $stmt->expr instanceof MethodCall
                && $stmt->expr->var instanceof Variable
                && is_string($stmt->expr->var->name)
                && array_key_exists($stmt->expr->var->name, $schemaVariables)
            ) {
                $statement = $stmt->expr;
                $connection = $schemaVariables[$stmt->expr->var->name];
            } elseif (
                $stmt->expr instanceof StaticCall
                && $stmt->expr->class instanceof Name
                && $stmt->expr->name instanceof Identifier
                && $this->isSchemaFacade($stmt->expr->class)
            ) {
                $statement = $stmt->expr;
            } else {
                $this->addDatabaseStatement($stmt->expr);

                continue;
            }

            if (!$statement->name instanceof Identifier) {
                continue;
            }

            if ($connection !== null) {
                $this->connectionStack[] = $this->modelSchema->getOrCreateConnection($connection);
            }

            match ($statement->name->name) {
                'create' => $this->alterTable($statement, creating: true),
                'table' => $this->alterTable($statement, creating: false),
                'drop', 'dropIfExists' => $this->dropTable($statement),
                'rename' => $this->renameTableThroughStaticCall($statement),
                default => null,
            };

            if ($connection === null) {
                continue;
            }

            array_pop($this->connectionStack);
        }
    }

    private function addDatabaseStatement(Expr $expression): void
    {
        if (
            !$expression instanceof StaticCall && !$expression instanceof MethodCall
            || !$expression->name instanceof Identifier
            || !in_array(strtolower($expression->name->name), ['statement', 'unprepared'], true)
            || $expression->isFirstClassCallable()
        ) {
            return;
        }

        $query = $expression->getArg('query', 0)?->value;

        if (!$query instanceof String_ || stripos($query->value, 'create') === false) {
            return;
        }

        $connection = $this->getCurrentConnection();
        $call = $expression instanceof StaticCall ? $expression : $expression->var;

        if (!$call instanceof StaticCall || !$call->class instanceof Name) {
            return;
        }

        if (!is_a($call->class->toCodeString(), DB::class, true)) {
            return;
        }

        if ($expression instanceof MethodCall) {
            if (
                !$call->name instanceof Identifier
                || !in_array(strtolower($call->name->name), ['connection', 'setconnection'], true)
            ) {
                return;
            }

            $name = $call->getArg('name', 0)?->value;

            if ($name instanceof String_) {
                $connection = $this->modelSchema->getOrCreateConnection($name->value);
            } elseif (
                $name !== null
                && (!$name instanceof ConstFetch || strtolower($name->name->toString()) !== 'null')
            ) {
                return;
            }
        }

        try {
            $tables = $this->sqlSchemaHelper->tables($query->value, $connection->name);
        } catch (SqlParserFailure|SqlParserNotAvailable) {
            // Schema dumps require a parser and fail without one. Literal SQL
            // in a migration is optional, so a missing parser is skipped.
            return;
        }

        foreach ($tables as $table) {
            if (isset($connection->tables[$table->name])) {
                continue;
            }

            $connection->setTable($table);
        }
    }

    private function isSchemaConnectionCall(Expr $expr): bool
    {
        return (
            $expr instanceof StaticCall
            && $expr->class instanceof Name
            && $expr->name instanceof Identifier
            && in_array($expr->name->name, ['connection', 'setConnection'], strict: true)
            && $this->isSchemaFacade($expr->class)
        );
    }

    private function getConnectionName(StaticCall $call): ?string
    {
        $connection = $call->getArgs()[0]->value ?? null;

        return $connection instanceof String_ ? $connection->value : null;
    }

    private function alterTable(StaticCall|MethodCall $call, bool $creating): void
    {
        if (!isset($call->args[0])) {
            return;
        }

        $tableName = $this->resolveName($call->getArgs()[0]->value);

        if ($tableName === null) {
            return;
        }

        if ($creating) {
            $this->getCurrentConnection()->setTable(new Table($tableName));
        }

        if (!isset($call->args[1])) {
            return;
        }

        $updateClosure = $call->getArgs()[1]->value;

        if (
            !$updateClosure instanceof Closure && !$updateClosure instanceof ArrowFunction
            || count($updateClosure->params) < 1
            || $updateClosure->params[0]->type instanceof Name
            && !is_a($updateClosure->params[0]->type->toCodeString(), Blueprint::class, true)
        ) {
            return;
        }

        $paramVar = $updateClosure->params[0]->var;

        if (!$paramVar instanceof Variable || !is_string($paramVar->name)) {
            return;
        }

        $argName = $paramVar->name;

        $this->processColumnUpdates($tableName, $argName, $this->getUpdateStatements($updateClosure));
    }

    /**
     * @param  Stmt[] $stmts
     *
     * @throws Exception
     */
    private function processColumnUpdates(string $tableName, string $argName, array $stmts): void
    {
        if (!isset($this->getCurrentConnection()->tables[$tableName])) {
            return;
        }

        $table = $this->getCurrentConnection()->tables[$tableName];

        foreach ($stmts as $stmt) {
            if (
                !$stmt instanceof Expression
                || !$stmt->expr instanceof MethodCall
                || !$stmt->expr->name instanceof Identifier
            ) {
                continue;
            }

            $rootVar = $stmt->expr;

            $nullable = false;
            $unsigned = false;

            while ($rootVar instanceof MethodCall) {
                if ($rootVar->name instanceof Identifier) {
                    if ($rootVar->name->name === 'nullable' && $this->getNullableArgumentValue($rootVar) === true) {
                        $nullable = true;
                    } elseif ($rootVar->name->name === 'unsigned') {
                        $unsigned = true;
                    }
                }

                $firstMethodCall = $rootVar;
                $rootVar = $rootVar->var;
            }

            if (
                !$rootVar instanceof Variable
                || $rootVar->name !== $argName
                || !$firstMethodCall->name instanceof Identifier
            ) {
                continue;
            }

            $methodName = $firstMethodCall->name->name;
            $firstArg = $firstMethodCall->getArgs()[0]->value ?? null;
            $secondArg = $firstMethodCall->getArgs()[1]->value ?? null;

            if (strtolower($methodName) === 'dropcolumn') {
                foreach ($firstMethodCall->getArgs() as $argument) {
                    if ($argument->unpack) {
                        continue;
                    }

                    $columns = $argument->value instanceof Array_ ? $argument->value->items : [$argument];

                    foreach ($columns as $column) {
                        if ($column->unpack) {
                            continue;
                        }

                        $name = $this->resolveName($column->value);

                        if ($name === null) {
                            continue;
                        }

                        $table->dropColumn($name);
                    }
                }

                continue;
            }

            if (Blueprint::hasMacro($methodName)) {
                $this->runMacro($methodName, $firstMethodCall, $table, $argName, $nullable, $stmt);

                continue;
            }

            // The methods that name their column after a model rather than
            // passing one, so the column has to be derived before the name
            // based dispatch below can do anything with it.
            if (in_array($methodName, self::MODEL_KEYED_METHODS, true)) {
                $modelArg = $firstMethodCall->getArg('model', 0);
                $columnArg = $firstMethodCall->getArg('column', 1);

                if ($modelArg === null || $modelArg->unpack || $columnArg?->unpack) {
                    continue;
                }

                $firstArg = $modelArg->value;
                $secondArg = $columnArg?->value;
                $dropping = in_array($methodName, ['dropForeignIdFor', 'dropConstrainedForeignIdFor'], true);
                $columnName = $secondArg === null ? null : $this->resolveName($secondArg);

                if ($dropping && $secondArg !== null) {
                    if (
                        $columnName === null
                        && !($secondArg instanceof ConstFetch && $secondArg->name->toLowerString() === 'null')
                    ) {
                        continue;
                    }

                    if ($columnName !== null && $columnName !== '' && $columnName !== '0') {
                        $table->dropColumn($columnName);

                        continue;
                    }
                }

                if ($firstArg instanceof ClassConstFetch && $firstArg->class instanceof Name) {
                    $modelClass = $firstArg->class->toCodeString();
                } elseif ($firstArg instanceof String_) {
                    $modelClass = $firstArg->value;
                } else {
                    continue;
                }

                $model = $this->modelHelper->getModelInstance($modelClass);

                if ($model === null) {
                    continue;
                }

                if ($dropping || $secondArg === null) {
                    $columnName = $model->getForeignKey();
                }

                if ($columnName === null) {
                    continue;
                }

                if ($dropping) {
                    $table->dropColumn($columnName);

                    continue;
                }

                $type = 'string';

                if ($methodName === 'foreignIdFor') {
                    $type = $this->modelSchema->hasModelColumn($model, $model->getKeyName())
                        ? $this->modelSchema->getModelColumn($model, $model->getKeyName())->readableType
                        : 'int';
                }

                $table->setColumn(new Column($columnName, $type, $nullable));

                continue;
            }

            $columnName = $firstArg === null ? null : $this->resolveName($firstArg);

            if ($columnName === null) {
                switch (strtolower($methodName)) {
                    case 'droptimestamps':
                    case 'droptimestampstz':
                        $table->dropColumn('created_at');
                        $table->dropColumn('updated_at');
                        continue 2;

                    case 'remembertoken':
                        $table->setColumn(new Column('remember_token', 'string', true));
                        continue 2;

                    case 'dropremembertoken':
                        $table->dropColumn('remember_token');
                        continue 2;

                    case 'timestamps':
                    case 'timestampstz':
                    case 'datetimes':
                    case 'nullabletimestamps':
                    case 'nullabletimestampstz':
                        $table->setColumn(new Column('created_at', 'string', true));
                        $table->setColumn(new Column('updated_at', 'string', true));
                        continue 2;
                }

                $defaultsMap = [
                    'softDeletes' => 'deleted_at',
                    'softDeletesTz' => 'deleted_at',
                    'softDeletesDatetime' => 'deleted_at',
                    'dropSoftDeletes' => 'deleted_at',
                    'dropSoftDeletesTz' => 'deleted_at',
                    'uuid' => 'uuid',
                    'id' => 'id',
                    'ulid' => 'ulid',
                    'ipAddress' => 'ip_address',
                    'macAddress' => 'mac_address',
                ];
                if (!array_key_exists($methodName, $defaultsMap)) {
                    continue;
                }

                $columnName = $defaultsMap[$methodName];
            }

            $secondArgArray = null;

            if ($secondArg instanceof Array_) {
                $secondArgArray = [];

                foreach ($secondArg->items as $arrayItem) {
                    if (!$arrayItem->value instanceof String_) {
                        continue;
                    }

                    $secondArgArray[] = $arrayItem->value->value;
                }
            }

            $method = strtolower($methodName);

            // `integer('votes')->unsigned()` declares the column
            // `unsignedInteger('votes')` does, so read it as that one.
            if ($unsigned && in_array($method, self::UNSIGNABLE_METHODS, true)) {
                $method = 'unsigned' . $method;
            }

            $this->processStatementAlterMethod(
                $method,
                $firstMethodCall,
                $table,
                $columnName,
                $nullable,
                $secondArg,
                $argName,
                $tableName,
                $secondArgArray,
                $stmt,
            );
        }
    }

    /**
     * Runs a macro on a blueprint that is never executed, to see its columns.
     *
     * @throws Exception
     */
    private function runMacro(
        string $macro,
        MethodCall $call,
        Table $table,
        string $argName,
        bool $nullable,
        Expression $stmt,
    ): void {
        $blueprint = rescue(function () use ($macro, $call, $table): Blueprint {
            $evaluator = new ConstExprEvaluator();
            $arguments = [];
            foreach ($call->getArgs() as $argument) {
                $arguments[$argument->name->name ?? count($arguments)] =
                    $this->resolveName($argument->value) ?? $evaluator->evaluateDirectly($argument->value);
            }

            $connection = DB::connection($this->getCurrentConnection()->name);
            $connection->getSchemaBuilder();
            $blueprint = new Blueprint($connection, $table->name);
            $blueprint->__call($macro, $arguments);

            return $blueprint;
        }, report: false);

        if (!$blueprint instanceof Blueprint) {
            return;
        }

        $columns = $blueprint->getColumns();
        foreach ($columns as $column) {
            /** @var array{type: string, name: string, nullable?: bool, unsigned?: bool, allowed?: array<int, mixed>, ...} $attributes */
            $attributes = $column->getAttributes();
            $type = strtolower($attributes['type']);
            $isUnsigned = ($attributes['unsigned'] ?? false) && in_array($type, self::UNSIGNABLE_METHODS, strict: true);

            $this->processStatementAlterMethod(
                $isUnsigned ? 'unsigned' . $type : $type,
                null,
                $table,
                $attributes['name'],
                ($attributes['nullable'] ?? false) || $nullable && count($columns) === 1,
                null,
                $argName,
                $table->name,
                $attributes['allowed'] ?? null,
                $stmt,
            );
        }

        foreach ($blueprint->getCommands() as $command) {
            /** @var array{name: string, columns?: list<string>, ...} $attributes */
            $attributes = $command->getAttributes();
            foreach ($attributes['name'] === 'dropColumn' ? $attributes['columns'] ?? [] : [] as $column) {
                $table->dropColumn($column);
            }
        }
    }

    /**
     * The table or column a literal or a class constant names.
     *
     * A constant only answers when it resolves to exactly one string.
     *
     * An enum case is reflected as a constant whose value is the case's
     * backing value, so a string-backed `Column::Email` would read as a column
     * named after the backing value. It is not one: Laravel has no idea what
     * to do with an enum here, and taking the backing value would declare a
     * column the migration never wrote, or overwrite the real one.
     */
    private function resolveName(Expr $value): ?string
    {
        if ($value instanceof String_) {
            return $value->value;
        }

        if (
            !$value instanceof ClassConstFetch
            || !$value->class instanceof Name
            || !$value->name instanceof Identifier
        ) {
            return null;
        }

        if ($value->class instanceof FullyQualified) {
            $className = $value->class->name;
        } else {
            $resolvedName = $value->class->getAttribute('resolvedName');

            if (!$resolvedName instanceof FullyQualified) {
                return null;
            }

            $className = $resolvedName->name;
        }

        if (!class_exists($className) && !interface_exists($className) && !enum_exists($className)) {
            return null;
        }

        $constant = (new ReflectionClass($className))->getReflectionConstant($value->name->toString());

        if ($constant === false || $constant->isEnumCase()) {
            return null;
        }

        /** @var mixed $name */
        $name = rescue(static fn() => $constant->getValue(), report: false);

        return is_string($name) ? $name : null;
    }

    private function dropTable(StaticCall|MethodCall $call): void
    {
        if (!isset($call->args[0]) || !$call->getArgs()[0]->value instanceof String_) {
            return;
        }

        $tableName = $call->getArgs()[0]->value->value;

        $this->getCurrentConnection()->dropTable($tableName);
    }

    private function renameTableThroughStaticCall(StaticCall|MethodCall $call): void
    {
        if (
            !isset($call->args[0], $call->args[1])
            || !$call->getArgs()[0]->value instanceof String_
            || !$call->getArgs()[1]->value instanceof String_
        ) {
            return;
        }

        $oldTableName = $call->getArgs()[0]->value->value;
        $newTableName = $call->getArgs()[1]->value->value;

        $this->getCurrentConnection()->renameTable($oldTableName, $newTableName);
    }

    private function renameTableThroughMethodCall(Table $oldTable, MethodCall $call): void
    {
        if (!isset($call->args[0]) || !$call->getArgs()[0]->value instanceof String_) {
            return;
        }

        /** @var String_ $methodCallArgument */
        $methodCallArgument = $call->getArgs()[0]->value;

        $oldTableName = $oldTable->name;
        $newTableName = $methodCallArgument->value;

        $this->getCurrentConnection()->renameTable($oldTableName, $newTableName);
    }

    private function getNullableArgumentValue(MethodCall $rootVar): bool
    {
        if (!array_key_exists(0, $rootVar->args)) {
            return true;
        }

        $arg = $rootVar->args[0];

        if (!$arg instanceof Arg) {
            return true;
        }

        $argExpression = $arg->value;

        if (!$argExpression instanceof ConstFetch) {
            return true;
        }

        return $argExpression->name->getFirst() === 'true';
    }

    /** @return Expression[] */
    private function getUpdateStatements(Closure|ArrowFunction $updateClosure): array
    {
        if ($updateClosure instanceof ArrowFunction) {
            return [new Expression($updateClosure->expr)];
        }

        $statements = [];

        foreach ($updateClosure->stmts as $updateStatement) {
            if ($updateStatement instanceof If_) {
                $statements = array_merge($statements, $this->nodeFinder->findInstanceOf(
                    $updateStatement,
                    Expression::class,
                ));

                continue;
            }

            if (!$updateStatement instanceof Expression) {
                continue;
            }

            $statements[] = $updateStatement;
        }

        return $statements;
    }

    /**
     * @param array<int, mixed> $secondArgArray
     *
     * @throws Exception
     */
    private function processStatementAlterMethod(
        string $method,
        ?MethodCall $firstMethodCall,
        Table $table,
        string $columnName,
        bool $nullable,
        mixed $secondArg,
        Expr|string $argName,
        string $tableName,
        ?array $secondArgArray,
        Expression $stmt,
    ): void {
        switch ($method) {
            case 'addcolumn':
                $this->processStatementAlterMethod(
                    strtolower($firstMethodCall->args[0]->value->value ?? ''),
                    null,
                    $table,
                    $firstMethodCall->args[1]->value->value ?? '',
                    $nullable,
                    $secondArg,
                    $argName,
                    $tableName,
                    $secondArgArray,
                    $stmt,
                );

                return;

            case 'biginteger':
            case 'integer':
            case 'mediuminteger':
            case 'smallinteger':
            case 'tinyinteger':
                $table->setColumn(new Column($columnName, 'int', $nullable));

                return;

            case 'year':
                $table->setColumn(new Column($columnName, 'int|numeric-string', $nullable));

                return;

                // Every auto-incrementing column is unsigned, as is a foreign id,
                // which is an unsigned big integer pointing at one.
            case 'bigincrements':
            case 'id':
            case 'increments':
            case 'integerincrements':
            case 'mediumincrements':
            case 'smallincrements':
            case 'tinyincrements':
            case 'unsignedbiginteger':
            case 'unsignedinteger':
            case 'unsignedmediuminteger':
            case 'unsignedsmallinteger':
            case 'unsignedtinyinteger':
            case 'foreignid':
                $table->setColumn(new Column($columnName, 'non-negative-int', $nullable));

                return;

            case 'char':
            case 'datetimetz':
            case 'date':
            case 'datetime':
            case 'ipaddress':
            case 'json':
            case 'jsonb':
            case 'linestring':
            case 'longtext':
            case 'macaddress':
            case 'mediumtext':
            case 'multilinestring':
            case 'string':
            case 'text':
            case 'time':
            case 'timestamp':
            case 'timestamptz':
            case 'timetz':
            case 'ulid':
            case 'uuid':
            case 'binary':
                $table->setColumn(new Column($columnName, 'string', $nullable));

                return;

            case 'boolean':
                $table->setColumn(new Column($columnName, 'bool', $nullable));

                return;

            case 'geometry':
            case 'geometrycollection':
            case 'multipoint':
            case 'multipolygon':
            case 'multipolygonz':
            case 'point':
            case 'polygon':
            case 'computed':
                $table->setColumn(new Column($columnName, 'mixed', $nullable));

                return;

            case 'double':
            case 'float':
            case 'unsigneddecimal':
            case 'decimal':
                $table->setColumn(new Column($columnName, 'float', $nullable));

                return;

            case 'after':
                if (
                    ($secondArg instanceof Closure || $secondArg instanceof ArrowFunction)
                    && isset($secondArg->params[0])
                    && $secondArg->params[0]->var instanceof Variable
                    && !$secondArg->params[0]->var->name instanceof Expr
                ) {
                    $argName = $secondArg->params[0]->var->name;
                    $this->processColumnUpdates($tableName, $argName, $this->getUpdateStatements($secondArg));
                }

                return;

            case 'dropcolumn':
                // Drops the foreign key index and the column it covers.
            case 'dropconstrainedforeignid':
            case 'dropifexists':
            case 'dropsoftdeletes':
            case 'dropsoftdeletestz':
            case 'removecolumn':
            case 'drop':
                $table->dropColumn($columnName);

                return;

                // Index and constraint methods. Their first argument names an
                // index or the columns one covers, never a column to declare, and
                // the default branch below would otherwise invent a column from it
                // or overwrite the real one with mixed.
            case 'dropforeign':
            case 'dropfulltext':
            case 'dropindex':
            case 'dropprimary':
            case 'dropspatialindex':
            case 'dropunique':
            case 'dropvectorindex':
            case 'foreign':
            case 'fulltext':
            case 'index':
            case 'primary':
            case 'rawindex':
            case 'renameindex':
            case 'spatialindex':
            case 'unique':
            case 'vectorindex':
                return;

            case 'dropmorphs':
                $table->dropColumn($columnName . '_type');
                $table->dropColumn($columnName . '_id');

                return;

            case 'enum':
                $table->setColumn(new Column($columnName, 'enum', $nullable, $secondArgArray));

                return;

            case 'morphs':
            case 'numericmorphs':
                $table->setColumn(new Column($columnName . '_type', 'string', $nullable));
                $table->setColumn(new Column($columnName . '_id', 'non-negative-int', $nullable));

                return;

            case 'nullablemorphs':
            case 'nullablenumericmorphs':
                $table->setColumn(new Column($columnName . '_type', 'string', true));
                $table->setColumn(new Column($columnName . '_id', 'non-negative-int', true));

                return;

            case 'nullableuuidmorphs':
            case 'nullableulidmorphs':
                $table->setColumn(new Column($columnName . '_type', 'string', true));
                $table->setColumn(new Column($columnName . '_id', 'string', true));

                return;

            case 'rename':
                /** @var MethodCall $methodCall */
                $methodCall = $stmt->expr;
                $this->renameTableThroughMethodCall($table, $methodCall);

                return;

            case 'renamecolumn':
                if ($secondArg instanceof String_) {
                    $table->renameColumn($columnName, $secondArg->value);
                }

                return;

            case 'set':
                $table->setColumn(new Column($columnName, 'set', $nullable, $secondArgArray));

                return;

            case 'softdeletes':
            case 'softdeletesdatetime':
            case 'softdeletestz':
                $table->setColumn(new Column($columnName, 'string', true));

                return;

            case 'uuidmorphs':
            case 'ulidmorphs':
                $table->setColumn(new Column($columnName . '_type', 'string', $nullable));
                $table->setColumn(new Column($columnName . '_id', 'string', $nullable));

                return;

            default:
                // We know a property exists with a name, we just don't know its type.
                $table->setColumn(new Column($columnName, 'mixed', $nullable));
        }
    }

    private function getCurrentConnection(): Connection
    {
        $connection = end($this->connectionStack);

        if ($connection === false) {
            throw new Exception('Connection not found');
        }

        return $connection;
    }
}
