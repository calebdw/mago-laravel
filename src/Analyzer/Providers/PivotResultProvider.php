<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ArrayHelper;
use CalebDW\MagoLaravel\Support\CallResultHelper;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use CalebDW\MagoLaravel\Support\RelationResultHelper;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;
use Mago\Sdk\Analyzer\Argument;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_map;
use function is_a;

/**
 * Keeps the pivot on what `$user->podcasts()->firstOrFail()->subscription` reads.
 *
 * The patches can only say `pivot`, so this has the relations that name it with
 * `as()`, and those whose models have a collection of their own.
 */
final class PivotResultProvider implements MethodReturnTypeProvider
{
    private const METHODS = [
        'get',
        'getResults',
        'findMany',
        'find',
        'findOr',
        'findOrFail',
        'first',
        'firstOr',
        'firstOrFail',
        'firstWhere',
        'paginate',
        'simplePaginate',
        'cursorPaginate',
        'cursor',
        'lazy',
        'lazyById',
        'lazyByIdDesc',
    ];

    public function __construct(
        private readonly RelationResultHelper $results,
        private readonly ModelBuilderHelper $builderHelper,
    ) {}

    public function getTargets(): array
    {
        return array_map(static fn(string $method): MethodTarget => MethodTarget::exact(
            BelongsToMany::class,
            $method,
        ), self::METHODS);
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $relations = $context->invocation->receiverType->atomicTypes ?? [];
        $relation = $relations[0] ?? null;
        $model = $relation instanceof NamedObjectType ? $this->results->getPivotModel($relation) : null;
        if ($model === null || $relations !== [$relation]) {
            return null;
        }

        $row = Type::fromAtomic($model);
        $name = $context->invocation->name;

        return match ($name) {
            'get', 'getresults', 'findmany' => $this->builderHelper->getCollectionType($model, $context->codebase),
            'first', 'firstwhere' => TypeParser::nullable($row),
            'firstorfail' => $row,
            'firstor' => self::addDefault($row, $context->invocation->arguments),
            'find', 'findor', 'findorfail' => $this->find($model, $context),
            'paginate' => Type::namedObject(LengthAwarePaginator::class, Type::int(), $row),
            'simplepaginate' => Type::namedObject(Paginator::class, Type::int(), $row),
            'cursorpaginate' => Type::namedObject(CursorPaginator::class, Type::int(), $row),
            default => Type::namedObject(LazyCollection::class, Type::int(), $row),
        };
    }

    private function find(NamedObjectType $model, ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $ids = $invocation->getArgument(0, '$id', 'id')?->type;
        if ($ids === null) {
            return null;
        }

        $isList = self::isList($ids);
        $row = Type::fromAtomic($model);
        $type = $isList ? $this->builderHelper->getCollectionType($model, $context->codebase) : $row;

        return match (true) {
            $invocation->name === 'findor' => self::addDefault($type, $invocation->arguments),
            $isList || $invocation->name === 'findorfail' => $type,
            default => TypeParser::nullable($type),
        };
    }

    private static function isList(Type $ids): bool
    {
        foreach ($ids->atomicTypes as $id) {
            $isList =
                $id instanceof ListType
                || $id instanceof KeyedArrayType
                || $id instanceof NamedObjectType && is_a($id->name, Arrayable::class, allow_string: true);
            if (!$isList) {
                return false;
            }
        }

        return true;
    }

    /** @param list<Argument> $arguments The closure comes last, as the columns may be left out. */
    private static function addDefault(Type $type, array $arguments): ?Type
    {
        foreach ($arguments as $argument) {
            $default = CallResultHelper::getReturned($argument->type);
            if ($default !== null) {
                return ArrayHelper::unique([$type, $default]);
            }
        }

        return null;
    }
}
