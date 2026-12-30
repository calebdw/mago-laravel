<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\SourceFile;

use function count;
use function in_array;
use function is_a;
use function strtolower;

/**
 * Knows which collection calls right after a query could have been part of it.
 */
final class FetchHelper
{
    /** The database can always do these. */
    public const QUERIES = [
        'count',
        'isempty',
        'isnotempty',
        'last',
        'pop',
        'skip',
        'slice',
        'take',
        'diff',
        'except',
        'find',
        'modelkeys',
        'only',
    ];

    /** The database can do these when they are about a column. */
    public const COLUMNS = [
        'average',
        'avg',
        'firstwhere',
        'max',
        'min',
        'pluck',
        'sum',
        'where',
        'wherestrict',
        'contains',
        'containsstrict',
    ];

    /** These change what the rows are, so that a query cannot take over. */
    private const GROUPED = ['groupby', 'distinct', 'having', 'union', 'unionall', 'limit', 'take', 'offset', 'skip'];

    public function __construct(
        private readonly ModelPropertyHelper $properties,
    ) {}

    public function isQueryable(
        CallExpression $call,
        string $method,
        NamedObjectType $collection,
        NodeAnalysisContext $context,
    ): bool {
        $previous = $call->receiver === null ? null : CallExpression::fromExpression($context->source, $call->receiver);
        if ($previous === null || !$this->isFetch($previous, $collection, $context->source)) {
            return false;
        }

        return match (true) {
            in_array($method, self::QUERIES, strict: true) => true,
            $method === 'first' => $call->arguments === [],
            $call->arguments === [] => in_array($method, self::COLUMNS, strict: true)
                && strtolower((string) $previous->getName($context->source)) === 'pluck',
            default => in_array($method, self::COLUMNS, strict: true)
                && $this->isColumn($context->argumentTypes[0] ?? null, $collection, $context),
        };
    }

    /** Whether the call before it is what runs the query. */
    private function isFetch(CallExpression $call, NamedObjectType $collection, SourceFile $source): bool
    {
        $isModels = is_a($collection->name, ModelCollection::class, allow_string: true);
        $first = $call;
        for ($link = $call; $link !== null; $link = $this->getPrevious($link, $source)) {
            $name = strtolower((string) $link->getName($source));
            // Whatever comes after an earlier fetch works on a collection.
            if (
                in_array($name, self::GROUPED, strict: true)
                || $link !== $call && in_array($name, ['get', 'all', 'pluck', 'collect'], strict: true)
            ) {
                return false;
            }

            $first = $link;
        }

        return (
            $this->startsQuery($first, $isModels, $source)
            && match (strtolower((string) $call->getName($source))) {
                'get' => true,
                'all' => $call->isStaticMethod(),
                'pluck' => !$isModels,
                default => false,
            }
        );
    }

    /** Caches and repositories have a `get()` as well, but theirs asks for something by name. */
    private function startsQuery(CallExpression $first, bool $isModels, SourceFile $source): bool
    {
        if ($first->receiver === null || !$first->isStaticMethod()) {
            return $isModels && ($first->arguments === [] || strtolower((string) $first->getName($source)) !== 'get');
        }

        $class = $source->getResolvedName($first->receiver)?->name;

        return match ($class) {
            null => $isModels,
            DB::class => true,
            default => is_a($class, Model::class, allow_string: true),
        };
    }

    private function getPrevious(CallExpression $call, SourceFile $source): ?CallExpression
    {
        return $call->receiver === null ? null : CallExpression::fromExpression($source, $call->receiver);
    }

    private function isColumn(?Type $argument, NamedObjectType $collection, NodeAnalysisContext $context): bool
    {
        $model = $collection->parameters[1]->atomicTypes[0] ?? null;
        $columns = LiteralHelper::getStrings($argument);
        if (!$model instanceof NamedObjectType || count($columns) !== 1) {
            return false;
        }

        return (
            is_a($model->name, Model::class, allow_string: true)
            && $this->properties->getAccessor($model->name, $columns[0], $context->codebase) === null
            && $this->properties->getColumn($model->name, $columns[0], $context->codebase) !== null
        );
    }
}
