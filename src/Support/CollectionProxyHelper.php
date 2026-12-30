<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\HigherOrderCollectionProxy;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\IntegerType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\MixedType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;

use function count;
use function is_a;

/**
 * Describes what `$users->map->name` results in.
 */
final class CollectionProxyHelper
{
    public function __construct(
        private readonly ColumnHelper $columns,
    ) {}

    public function getProxy(Type $receiver): ?CollectionProxy
    {
        $proxy = $receiver->atomicTypes[0];
        if (
            count($receiver->atomicTypes) !== 1
            || !$proxy instanceof NamedObjectType
            || $proxy->name !== HigherOrderCollectionProxy::class
        ) {
            return null;
        }

        [$method, $value, $collection] = [...($proxy->parameters ?? []), null, null, null];
        $name = $method?->getLiteralString();

        return $name === null || $value === null || $collection === null
            ? null
            : new CollectionProxy($name, $value, $collection);
    }

    /** The type of every member when the items themselves are `mixed`, null when they are not. */
    public function getUnknownItem(CollectionProxy $proxy): ?Type
    {
        return $proxy->value->atomicTypes[0] instanceof MixedType ? $proxy->value : null;
    }

    /** @param Type $member The type of the property or method, read from a single item. */
    public function getResult(CollectionProxy $proxy, Type $member): Type
    {
        return match ($proxy->method) {
            'average', 'avg', 'percentage' => TypeParser::nullable(Type::float()),
            'contains', 'doesntContain', 'every', 'hasMany', 'hasSole', 'some' => Type::bool(),
            'first', 'last' => TypeParser::nullable($proxy->value),
            'max', 'min' => $member,
            'sum' => $this->isInteger($member) ? Type::int() : TypeParser::union(Type::int(), Type::float()),
            'map' => Type::namedObject(Collection::class, $this->getKey($proxy), $member),
            'flatMap' => Type::namedObject(Collection::class, TypeParser::arrayKey(), $this->getItems($member)),
            'keyBy' => $this->rekey($proxy, $this->columns->getKeyType($member), $proxy->value),
            'groupBy' => $this->rekey($proxy, $this->columns->getKeyType($member), $proxy->collection),
            'partition' => $this->rekey($proxy, Type::int(), $proxy->collection),
            default => $proxy->collection,
        };
    }

    private function rekey(CollectionProxy $proxy, Type $key, Type $value): Type
    {
        $collection = $proxy->collection->atomicTypes[0];

        return $collection instanceof NamedObjectType && count($collection->parameters ?? []) === 2
            ? Type::namedObject($collection->name, $key, $value)
            : Type::namedObject(Collection::class, $key, $value);
    }

    private function getKey(CollectionProxy $proxy): Type
    {
        $collection = $proxy->collection->atomicTypes[0];

        return $collection instanceof NamedObjectType && count($collection->parameters ?? []) === 2
            ? $collection->parameters[0]
            : TypeParser::arrayKey();
    }

    private function getItems(Type $type): Type
    {
        $items = [];
        foreach ($type->atomicTypes as $atomicType) {
            $item = match (true) {
                $atomicType instanceof ListType => $atomicType->elementType,
                $atomicType instanceof KeyedArrayType => $atomicType->valueType,
                !$atomicType instanceof NamedObjectType => null,
                is_a($atomicType->name, Relation::class, allow_string: true) => $atomicType->parameters[0] ?? null,
                is_a($atomicType->name, Enumerable::class, allow_string: true) => $atomicType->parameters[1] ?? null,
                default => null,
            };
            if ($item === null) {
                return Type::mixed();
            }

            $items[] = $item;
        }

        return TypeParser::union(...$items);
    }

    private function isInteger(Type $type): bool
    {
        foreach ($type->atomicTypes as $atomicType) {
            if (!$atomicType instanceof ScalarType || !$atomicType->refinement instanceof IntegerType) {
                return false;
            }
        }

        return true;
    }
}
