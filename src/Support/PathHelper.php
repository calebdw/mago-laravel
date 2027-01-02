<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Argument;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;

use function count;

/**
 * Finds what `data_get($user, 'address.city')` and `Arr::get($data, $key)` read.
 */
final class PathHelper
{
    public function __construct(
        private readonly ColumnHelper $columns,
    ) {}

    /** What is at a path like `user.name`, or the default when it is missing. */
    public function read(Type $row, ?Argument $key, ?Argument $default, Codebase $codebase): ?Type
    {
        $types = [];
        foreach (ArgumentHelper::getPaths($key) ?? [] as $path) {
            $type = $this->columns->getAt(
                $row,
                $path,
                $codebase,
                $default === null ? Type::null() : ShapeHelper::getValue($default->type),
            );
            // A string that is not known may have dots, and so reach into what it finds.
            $isOpen = ($path[0] ?? null) instanceof Type && count($path) === 1 && !KeyHelper::isInt($path[0]);
            if ($type === null || $isOpen && self::isNested($type)) {
                return null;
            }

            $types[] = $type;
        }

        $type = ArrayHelper::unique($types);

        return $type === null || ArrayHelper::isMixed($type) ? null : $type;
    }

    private static function isNested(Type $type): bool
    {
        foreach ($type->atomicTypes as $atomicType) {
            if (!$atomicType instanceof ScalarType && !$atomicType instanceof SimpleAtomicType) {
                return true;
            }
        }

        return false;
    }
}
