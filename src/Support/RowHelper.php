<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Enumerable;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\EnumType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;

use function array_map;
use function is_a;

/**
 * Reads one key of a row, as `data_get($row, 'name')` does for a model, an array or an enum.
 */
final class RowHelper
{
    public function __construct(
        private readonly ModelPropertyResolver $properties,
    ) {}

    /** Reads a key that is only known by its type. */
    public static function readAny(AtomicType $row, Type $key, Type $default): ?Type
    {
        if ($row instanceof ScalarType || self::isNull($row)) {
            return $default;
        }

        if (!$row instanceof KeyedArrayType) {
            $item = ArrayHelper::getItem($row);

            return $item === null ? null : ArrayHelper::unique([$item, $default]);
        }

        $types = [];
        foreach (ArrayHelper::getKnownItems($row) as $item) {
            $types[] = KeyHelper::isInt($key) && $item->key->kind !== ArrayKeyKind::Integer
                ? Type::never()
                : $item->type;
        }

        return ArrayHelper::unique([...$types, ...($row->valueType === null ? [] : [$row->valueType]), $default]);
    }

    public static function isNull(AtomicType $type): bool
    {
        return $type instanceof SimpleAtomicType && $type->kind === SimpleAtomicTypeKind::Null;
    }

    /** `data_get()` takes an attribute that is null for one that is missing. */
    private static function replaceNull(?Type $type, Type $default): ?Type
    {
        return $type === null
            ? null
            : ArrayHelper::unique(array_map(static fn(AtomicType $member): Type => self::isNull($member)
                ? $default
                : Type::fromAtomic($member), $type->atomicTypes));
    }

    public function read(AtomicType $row, string $column, Codebase $codebase, Type $default): ?Type
    {
        return match (true) {
            $row instanceof NamedObjectType => $this->readObject($row, $column, $codebase, $default),
            $row instanceof KeyedArrayType, $row instanceof ListType => self::readArray($row, $column, $default),
            $row instanceof ScalarType, self::isNull($row) => $default,
            $row instanceof EnumType && $column === 'name' => Type::string(),
            $row instanceof EnumType && $column === 'value' => $codebase->getEnum($row->name)?->enumType,
            default => null,
        };
    }

    private function readObject(NamedObjectType $row, string $column, Codebase $codebase, Type $default): ?Type
    {
        if (is_a($row->name, Model::class, allow_string: true)) {
            return self::replaceNull(
                $this->properties->getReadType($row->name, $column, $codebase)
                ?? $codebase->getDeclaringProperty($row->name, '$' . $column)?->type?->type,
                $default,
            );
        }

        if (!is_a($row->name, Enumerable::class, allow_string: true)) {
            return $codebase->getDeclaringProperty($row->name, '$' . $column)?->type?->type;
        }

        $item = ArrayHelper::getItem($row);

        return $item === null ? null : ArrayHelper::unique([$item, $default]);
    }

    private static function readArray(KeyedArrayType|ListType $row, string $column, Type $default): ?Type
    {
        foreach (ArrayHelper::getKnownItems($row) as $item) {
            if ((string) $item->key->value === $column) {
                return $item->optional ? Type::union($item->type, $default) : $item->type;
            }
        }

        $other = $row instanceof ListType ? $row->elementType : $row->valueType;

        return $other === null ? $default : ArrayHelper::unique([$other, $default]);
    }
}
