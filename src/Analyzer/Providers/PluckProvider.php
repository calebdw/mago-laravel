<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\ColumnHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;

use function count;
use function end;
use function explode;
use function is_a;

/**
 * Types `pluck()` and `value()` by the columns they are asked for.
 */
final class PluckProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly ColumnHelper $columns,
    ) {}

    public function getTargets(): array
    {
        $targets = [MethodTarget::exact(Enumerable::class, 'pluck')];
        foreach ([ModelCallProvider::QUERIES, Builder::class, Relation::class] as $class) {
            $targets[] = MethodTarget::exact($class, 'pluck');
            $targets[] = MethodTarget::exact($class, 'value');
        }

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $types = [];
        foreach ($context->invocation->receiverType->atomicTypes ?? [] as $receiver) {
            $type = $this->resolve($receiver, $context);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    private function resolve(AtomicType $receiver, ReturnTypeProviderContext $context): ?Type
    {
        if (!$receiver instanceof NamedObjectType) {
            return null;
        }

        $isCollection = is_a($receiver->name, Enumerable::class, allow_string: true);
        $row = $isCollection ? $this->getItem($receiver) : $this->getModel($receiver, $context);
        if ($row === null) {
            return null;
        }

        $invocation = $context->invocation;
        $value = $this->getArgument($invocation, 0, $isCollection ? 'value' : 'column');
        if ($value !== null && !$isCollection) {
            $value = $this->withoutTable($value);
        }

        $type = $value === null ? null : $this->columns->getType($row, $value, $context->codebase);
        if ($type === null) {
            return null;
        }

        if ($invocation->name === 'value') {
            return TypeParser::nullable($type);
        }

        $key = Type::int();
        if ($invocation->getArgument(1, '$key', 'key') !== null) {
            $column = $this->getArgument($invocation, 1, 'key');
            if ($column === null) {
                return null;
            }

            $key = $this->columns->getKeyType($this->columns->getType(
                $row,
                $isCollection ? $column : $this->withoutTable($column),
                $context->codebase,
            ));
            $key = $isCollection ? $key : self::widen($key);
        }

        return Type::namedObject(
            is_a($receiver->name, LazyCollection::class, allow_string: true)
                ? LazyCollection::class
                : Collection::class,
            $key,
            $type,
        );
    }

    /** A `Collection<int, string>` accepts no keys that are more precise, as it does not only read them. */
    private static function widen(Type $key): Type
    {
        $types = [];
        foreach ($key->atomicTypes as $type) {
            $types[] = match ($type instanceof ScalarType ? $type->kind : null) {
                ScalarTypeKind::Integer => Type::int(),
                ScalarTypeKind::String => Type::string(),
                default => Type::fromAtomic($type),
            };
        }

        return TypeParser::union(...$types);
    }

    private function getArgument(Invocation $invocation, int $index, string $name): ?string
    {
        return $invocation->getArgument($index, '$' . $name, $name)?->type?->getLiteralString();
    }

    /** In a query `users.name` is a column of a table, not a path as it is in a collection. */
    private function withoutTable(string $column): string
    {
        $segments = explode('.', $column);

        return end($segments);
    }

    /** Collections of the application may order their templates differently. */
    private function getItem(NamedObjectType $collection): ?Type
    {
        return match ($collection->name) {
            Collection::class, EloquentCollection::class, LazyCollection::class => $collection->parameters[1] ?? null,
            default => is_a($collection->name, EloquentCollection::class, allow_string: true)
                && count($collection->parameters ?? []) === 2
                    ? $collection->parameters[1] ?? null
                    : null,
        };
    }

    private function getModel(NamedObjectType $receiver, ReturnTypeProviderContext $context): ?Type
    {
        $model = $this->calls->getModel($receiver, $context->codebase);

        return $model === null ? null : Type::fromAtomic($model);
    }
}
