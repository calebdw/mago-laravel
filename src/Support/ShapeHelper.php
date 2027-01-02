<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Argument;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;

use function array_filter;
use function array_map;
use function array_values;
use function in_array;
use function is_a;

/**
 * Works out what is left of an array after a few keys were picked, left out or flattened.
 */
final class ShapeHelper
{
    public function __construct(
        private readonly ColumnHelper $columns,
    ) {}

    /** What a default gives, as Laravel calls it when it is a closure. */
    public static function getValue(?Type $default): Type
    {
        return CallResultHelper::getReturned($default) ?? $default ?? Type::mixed();
    }

    /** What is at a path like `user.name`, or the default when it is missing. */
    public function read(Type $row, string $path, ?Argument $default, Codebase $codebase): ?Type
    {
        $type = $this->columns->getType(
            $row,
            $path,
            $codebase,
            $default === null ? null : self::getValue($default->type),
        );

        return $type === null || ArrayHelper::isMixed($type) ? null : $type;
    }

    /** @param list<string> $keys */
    public static function only(AtomicType $array, array $keys): ?Type
    {
        if (!$array instanceof KeyedArrayType && !$array instanceof ListType) {
            return null;
        }

        $known = [];
        foreach (ArrayHelper::getKnownItems($array) as $item) {
            $known[(string) $item->key->value] = $item;
        }

        $other = $array instanceof ListType ? $array->elementType : $array->valueType;
        $items = [];
        foreach ($keys as $key) {
            $item =
                $known[$key]
                ?? (
                    $other === null || ArrayHelper::isSealed($array)
                        ? null
                        : new ArrayItem(ArrayHelper::createKey($key), true, $other)
                );
            if ($item !== null) {
                $items[$key] = $item;
            }
        }

        return ArrayHelper::createShape(array_values($items));
    }

    /** @param list<string> $keys */
    public static function except(AtomicType $array, array $keys): ?Type
    {
        if (!$array instanceof KeyedArrayType) {
            return null;
        }

        $items = array_values(array_filter(
            $array->knownItems ?? [],
            static fn(ArrayItem $item): bool => !in_array((string) $item->key->value, $keys, strict: true),
        ));
        if ($array->valueType === null) {
            return ArrayHelper::createShape($items);
        }

        return Type::fromAtomic(
            new KeyedArrayType($items === [] ? null : $items, $array->keyType, $array->valueType, nonEmpty: false),
        );
    }

    /** @param list<Argument> $arguments The keys to pick from each item. */
    public function select(Type $item, array $arguments, Codebase $codebase): ?Type
    {
        $keys = ArgumentHelper::getKeys($arguments);
        if ($keys === null || $keys === []) {
            return null;
        }

        $shapes = [];
        foreach ($item->atomicTypes as $atomicType) {
            $shape = $atomicType instanceof NamedObjectType && is_a($atomicType->name, Model::class, allow_string: true)
                ? $this->selectColumns($atomicType, $keys, $codebase)
                : self::only($atomicType, $keys);
            if ($shape === null) {
                return null;
            }

            $shapes[] = $shape;
        }

        return TypeParser::union(...$shapes);
    }

    /** Unlike `flatten()`, this drops an item that is not an array. */
    public static function collapse(Type $item): ?Type
    {
        $types = [];
        foreach ($item->atomicTypes as $atomicType) {
            $inner = ArrayHelper::getItem($atomicType);
            if ($inner === null) {
                return null;
            }

            $types[] = $inner;
        }

        return ArrayHelper::unique($types);
    }

    /** @param float|int|null $depth Null when it is not known. */
    public static function flatten(Type $item, float|int|null $depth): ?Type
    {
        if ($depth === null) {
            return null;
        }

        $types = [];
        foreach ($item->atomicTypes as $atomicType) {
            $isArray = $atomicType instanceof ListType || $atomicType instanceof KeyedArrayType;
            $inner = ArrayHelper::getItem($atomicType);
            if ($inner === null || $depth < 1) {
                if ($isArray && $depth >= 1) {
                    return null;
                }

                $types[] = Type::fromAtomic($atomicType);

                continue;
            }

            $flat = $depth > 1 ? self::flatten($inner, $depth - 1) : $inner;
            if ($flat === null) {
                return null;
            }

            $types[] = $flat;
        }

        return ArrayHelper::unique($types);
    }

    /**
     * A column that is null is left out.
     *
     * @param list<string> $keys
     */
    private function selectColumns(NamedObjectType $model, array $keys, Codebase $codebase): ?Type
    {
        $items = [];
        foreach ($keys as $key) {
            $type = $this->columns->getType(Type::fromAtomic($model), $key, $codebase);
            if ($type === null) {
                return null;
            }

            $present = array_filter(
                $type->atomicTypes,
                static fn(AtomicType $member): bool => !(
                    $member instanceof SimpleAtomicType
                    && $member->kind === SimpleAtomicTypeKind::Null
                ),
            );
            if ($present !== []) {
                $items[$key] = new ArrayItem(
                    ArrayHelper::createKey($key),
                    $present !== $type->atomicTypes,
                    TypeParser::union(...array_map(Type::fromAtomic(...), array_values($present))),
                );
            }
        }

        return ArrayHelper::createShape(array_values($items));
    }
}
