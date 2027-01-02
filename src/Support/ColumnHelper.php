<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Argument;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\EnumType;
use Mago\Sdk\Analyzer\Type\IntegerType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\StringType;
use Stringable;

use function array_slice;
use function count;
use function explode;
use function implode;
use function is_a;
use function str_contains;

/**
 * Finds the type `data_get()` reads from a row, be it a model or an array.
 */
final class ColumnHelper
{
    public function __construct(
        private readonly ModelPropertyResolver $properties,
    ) {}

    /**
     * @param Type|null $default What to give for a key that may be missing, `null` by default.
     *
     * @return Type|null Null when any of the rows has no such column.
     */
    public function getType(Type $row, string $path, Codebase $codebase, ?Type $default = null): ?Type
    {
        $default ??= Type::null();
        $segments = explode('.', $path);
        $rest = implode('.', array_slice($segments, offset: 1));

        if ($segments[0] === '*') {
            return $this->getList($row, $rest, $codebase);
        }

        $types = [];
        foreach ($row->atomicTypes as $atomicType) {
            $type = $this->read($atomicType, $segments[0], $codebase, $default);
            if ($type !== null && $rest !== '') {
                $type = $this->getType($type, $rest, $codebase, $default);
            }

            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return TypeParser::union(...$types);
    }

    /**
     * The type of an array key made from a value. PHP turns numeric strings
     * into integers, but only a string known to be numeric is worth that doubt.
     * It makes an empty string of null, which an integer has no place for.
     */
    public function getKeyType(?Type $value): Type
    {
        $keys = [];
        $kinds = [];
        foreach ($value->atomicTypes ?? [] as $atomicType) {
            $key = self::getKey($atomicType);
            if ($key === null) {
                return TypeParser::arrayKey();
            }

            $keys[] = $key;
            $kinds[self::isInt($key) ? 'int' : 'string'] = true;
        }

        if (count($kinds) > 1) {
            return TypeParser::arrayKey();
        }

        return ArrayHelper::unique($keys) ?? TypeParser::arrayKey();
    }

    private static function isInt(Type $key): bool
    {
        $type = $key->atomicTypes[0];

        return $type instanceof ScalarType && $type->kind === ScalarTypeKind::Integer;
    }

    private static function getKey(AtomicType $value): ?Type
    {
        $refinement = $value instanceof ScalarType ? $value->refinement : null;

        return match (true) {
            $refinement instanceof IntegerType,
            $refinement instanceof StringType && !$refinement->numeric,
                => Type::fromAtomic($value),
            $value instanceof ScalarType && $value->kind === ScalarTypeKind::Boolean => Type::int(),
            $value instanceof SimpleAtomicType && $value->kind === SimpleAtomicTypeKind::Null,
            $value instanceof NamedObjectType && is_a($value->name, Stringable::class, allow_string: true),
                => Type::string(),
            default => null,
        };
    }

    /** What a call like `keyBy('name')` or `keyBy(fn ($user) => $user->name)` picks from each item. */
    public function getSelected(Type $item, ?Argument $argument, Codebase $codebase): ?Type
    {
        $path = $argument?->type?->getLiteralString();
        $type = $path === null
            ? CallResultHelper::getReturned($argument?->type)
            : $this->getType($item, $path, $codebase);

        return $type === null || ArrayHelper::isMixed($type) ? null : $type;
    }

    /** Reads the rest of a path like `*.name` from each item. */
    private function getList(Type $rows, string $rest, Codebase $codebase): ?Type
    {
        $items = [];
        foreach ($rows->atomicTypes as $atomicType) {
            $item = ArrayHelper::getItem($atomicType);
            if ($item === null || str_contains($rest, '*')) {
                return null;
            }

            $items[] = $item;
        }

        $item = TypeParser::union(...$items);
        $type = $rest === '' ? $item : $this->getType($item, $rest, $codebase);

        return $type === null ? null : Type::list($type);
    }

    private function read(AtomicType $row, string $column, Codebase $codebase, Type $default): ?Type
    {
        if ($row instanceof NamedObjectType && is_a($row->name, Model::class, allow_string: true)) {
            return (
                $this->properties->getReadType($row->name, $column, $codebase)
                ?? $codebase->getDeclaringProperty($row->name, '$' . $column)?->type?->type
            );
        }

        if ($row instanceof NamedObjectType) {
            return $codebase->getDeclaringProperty($row->name, '$' . $column)?->type?->type;
        }

        if ($row instanceof EnumType) {
            return match ($column) {
                'name' => Type::string(),
                'value' => $codebase->getEnum($row->name)?->enumType,
                default => null,
            };
        }

        if ($row instanceof KeyedArrayType || $row instanceof ListType) {
            foreach (ArrayHelper::getKnownItems($row) as $item) {
                if ((string) $item->key->value === $column) {
                    return $item->optional ? Type::union($item->type, $default) : $item->type;
                }
            }

            $other = $row instanceof ListType ? $row->elementType : $row->valueType;

            return $other === null ? $default : ArrayHelper::unique([$other, $default]);
        }

        return $row instanceof SimpleAtomicType && $row->kind === SimpleAtomicTypeKind::Null ? $default : null;
    }
}
