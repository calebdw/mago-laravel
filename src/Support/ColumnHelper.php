<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\IntegerType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\StringType;

use function array_slice;
use function explode;
use function implode;
use function is_a;

/**
 * Finds the type `data_get()` reads from a row, be it a model or an array.
 */
final class ColumnHelper
{
    public function __construct(
        private readonly ModelPropertyResolver $properties,
    ) {}

    /** @return Type|null Null when any of the rows has no such column. */
    public function getType(Type $row, string $path, Codebase $codebase): ?Type
    {
        $segments = explode('.', $path);
        $rest = implode('.', array_slice($segments, offset: 1));

        $types = [];
        foreach ($row->atomicTypes as $atomicType) {
            $type = $this->read($atomicType, $segments[0], $codebase);
            if ($type !== null && $rest !== '') {
                $type = $this->getType($type, $rest, $codebase);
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
     */
    public function getKeyType(?Type $value): Type
    {
        foreach ($value->atomicTypes ?? [] as $atomicType) {
            $refinement = $atomicType instanceof ScalarType ? $atomicType->refinement : null;
            $isKey = $refinement instanceof IntegerType || $refinement instanceof StringType && !$refinement->numeric;
            if (!$isKey) {
                return TypeParser::arrayKey();
            }
        }

        return $value ?? TypeParser::arrayKey();
    }

    private function read(AtomicType $row, string $column, Codebase $codebase): ?Type
    {
        if ($row instanceof NamedObjectType && is_a($row->name, Model::class, allow_string: true)) {
            return $this->properties->getReadType($row->name, $column, $codebase);
        }

        if ($row instanceof NamedObjectType) {
            return $codebase->getDeclaringProperty($row->name, '$' . $column)?->type?->type;
        }

        if ($row instanceof KeyedArrayType) {
            foreach ($row->knownItems ?? [] as $item) {
                if ((string) $item->key->value === $column) {
                    return $item->optional ? TypeParser::nullable($item->type) : $item->type;
                }
            }
        }

        return $row instanceof SimpleAtomicType && $row->kind === SimpleAtomicTypeKind::Null ? Type::null() : null;
    }
}
