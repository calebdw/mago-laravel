<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Mago\Sdk\Analyzer\Argument;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;

use function array_slice;
use function explode;
use function in_array;

/**
 * Finds the type `data_get()` reads from a row, be it a model or an array.
 */
final class ColumnHelper
{
    public function __construct(
        private readonly RowHelper $rows,
    ) {}

    /**
     * @param Type|null $default What to give for a key that may be missing, `null` by default.
     *
     * @return Type|null Null when any of the rows has no such column.
     */
    public function getType(Type $row, string $path, Codebase $codebase, ?Type $default = null): ?Type
    {
        return $this->getAt($row, explode('.', $path), $codebase, $default ?? Type::null());
    }

    /** @param list<string|Type> $path A segment that is not written out is given by its type. */
    public function getAt(Type $row, array $path, Codebase $codebase, Type $default): ?Type
    {
        if ($path === []) {
            return $row;
        }

        $segment = $path[0];
        $rest = array_slice($path, offset: 1);
        if ($segment === '*') {
            return $this->getList($row, $rest, $codebase, $default);
        }

        $types = [];
        foreach ($row->atomicTypes as $atomicType) {
            $type = $segment instanceof Type
                ? RowHelper::readAny($atomicType, $segment, $default)
                : $this->rows->read($atomicType, $segment, $codebase, $default);
            $type = $type === null ? null : $this->getAt($type, $rest, $codebase, $default);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return TypeParser::union(...$types);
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

    /**
     * Reads the rest of a path like `*.name` from each item. Another `*` makes one list of them all.
     *
     * @param list<string|Type> $rest
     */
    private function getList(Type $rows, array $rest, Codebase $codebase, Type $default): ?Type
    {
        $types = [];
        foreach ($rows->atomicTypes as $atomicType) {
            if (RowHelper::isNull($atomicType)) {
                $types[] = $default;

                continue;
            }

            $item = ArrayHelper::getItem($atomicType);
            $type = $item === null ? null : $this->getAt($item, $rest, $codebase, Type::null());
            $type = $type !== null && in_array('*', $rest, strict: true) ? ShapeHelper::collapse($type) : $type;
            if ($type === null) {
                return null;
            }

            $types[] = Type::list($type);
        }

        return ArrayHelper::unique($types);
    }
}
