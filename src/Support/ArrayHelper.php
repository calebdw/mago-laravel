<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\ArrayKey;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\MixedType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;

use function array_map;
use function array_values;
use function count;
use function is_a;

/**
 * Looks inside arrays and collections.
 */
final class ArrayHelper
{
    /** Null for anything that holds no items, or when they are not known. */
    public static function getItem(AtomicType $type): ?Type
    {
        $item = match (true) {
            $type instanceof ListType, $type instanceof KeyedArrayType => self::unique([
                ...array_map(static fn(ArrayItem $known): Type => $known->type, self::getKnownItems($type)),
                ...self::getOtherItems($type),
            ]),
            $type instanceof NamedObjectType => self::getCollectionItem($type),
            default => null,
        };

        return $item === null || self::isMixed($item) ? null : $item;
    }

    public static function getKey(AtomicType $type): ?Type
    {
        if ($type instanceof ListType) {
            return Type::int();
        }

        if ($type instanceof NamedObjectType) {
            return self::getCollectionItem($type) === null ? null : $type->parameters[0] ?? null;
        }

        if (!$type instanceof KeyedArrayType) {
            return null;
        }

        $keys = array_map(static fn(ArrayItem $item): Type => $item->key->kind === ArrayKeyKind::Integer
            ? Type::int()
            : Type::string(), $type->knownItems ?? []);

        return self::unique($type->keyType === null ? $keys : [...$keys, $type->keyType]);
    }

    /** @return list<ArrayItem> */
    public static function getKnownItems(ListType|KeyedArrayType $type): array
    {
        if ($type instanceof KeyedArrayType) {
            return array_values($type->knownItems ?? []);
        }

        $items = [];
        foreach ($type->knownElements ?? [] as $element) {
            $items[] = new ArrayItem(
                new ArrayKey(ArrayKeyKind::Integer, $element->index),
                $element->optional,
                $element->type,
            );
        }

        return $items;
    }

    /** Whether an array has no other items than the known ones. */
    public static function isSealed(ListType|KeyedArrayType $type): bool
    {
        return self::unique(self::getOtherItems($type)) === null;
    }

    /** @param list<ArrayItem> $items */
    public static function createShape(array $items): Type
    {
        $nonEmpty = false;
        foreach ($items as $item) {
            $nonEmpty = $nonEmpty || !$item->optional;
        }

        return Type::fromAtomic(new KeyedArrayType($items === [] ? null : $items, null, null, $nonEmpty));
    }

    /** PHP makes an integer of a key like `'1'`. */
    public static function createKey(string $key): ArrayKey
    {
        return (string) (int) $key === $key
            ? new ArrayKey(ArrayKeyKind::Integer, (int) $key)
            : new ArrayKey(ArrayKeyKind::String, $key);
    }

    /** @param list<Type> $types */
    public static function unique(array $types): ?Type
    {
        $unique = [];
        foreach ($types as $type) {
            if (self::isMixed($type)) {
                return Type::mixed();
            }

            foreach ($type->atomicTypes as $atomicType) {
                if (self::isNever($atomicType)) {
                    continue;
                }

                $member = Type::fromAtomic($atomicType);
                $unique[$member->encode()] = $member;
            }
        }

        return $unique === [] ? null : TypeParser::union(...array_values($unique));
    }

    public static function isMixed(Type $type): bool
    {
        foreach ($type->atomicTypes as $atomicType) {
            if ($atomicType instanceof MixedType) {
                return true;
            }
        }

        return false;
    }

    /** @return list<Type> */
    private static function getOtherItems(ListType|KeyedArrayType $type): array
    {
        $other = $type instanceof ListType ? $type->elementType : $type->valueType;

        return $other === null ? [] : [$other];
    }

    private static function isNever(AtomicType $type): bool
    {
        return $type instanceof SimpleAtomicType && $type->kind === SimpleAtomicTypeKind::Never;
    }

    /** Collections of the application may order their templates differently. */
    private static function getCollectionItem(NamedObjectType $collection): ?Type
    {
        return match ($collection->name) {
            Collection::class, EloquentCollection::class, LazyCollection::class => $collection->parameters[1] ?? null,
            default => is_a($collection->name, EloquentCollection::class, allow_string: true)
                && count($collection->parameters ?? []) === 2
                    ? $collection->parameters[1] ?? null
                    : null,
        };
    }
}
