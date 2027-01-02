<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;

use function count;

/**
 * Reads the strings that are written out in the code.
 */
final class LiteralHelper
{
    /** @return list<string> */
    public static function getStrings(?Type $type): array
    {
        $strings = [];
        foreach ($type->atomicTypes ?? [] as $atomicType) {
            $string = Type::fromAtomic($atomicType)->getLiteralString();
            if ($string !== null) {
                $strings[] = $string;
            }
        }

        return $strings;
    }

    /**
     * The keys in a list like `['title', 0]`, which may also be empty.
     *
     * @return list<string>|null Null when one of them is not known.
     */
    public static function getKeys(?Type $type): ?array
    {
        $list = $type->atomicTypes[0] ?? null;
        if (
            !$list instanceof KeyedArrayType && !$list instanceof ListType
            || count($type->atomicTypes ?? []) !== 1
            || !ArrayHelper::isSealed($list)
        ) {
            return null;
        }

        $keys = [];
        foreach (ArrayHelper::getKnownItems($list) as $item) {
            $key = $item->type->getLiteralString() ?? $item->type->getLiteralInt();
            if ($item->optional || $key === null) {
                return null;
            }

            $keys[] = (string) $key;
        }

        return $keys;
    }

    /**
     * The strings in a list like `['title', 'body']`.
     *
     * @return list<string>|null Null when one of them is not known.
     */
    public static function getList(?Type $type): ?array
    {
        $list = $type->atomicTypes[0] ?? null;
        if (count($type->atomicTypes ?? []) !== 1) {
            return null;
        }

        $items = match (true) {
            $list instanceof ListType => $list->knownElements,
            $list instanceof KeyedArrayType && $list->valueType === null => $list->knownItems,
            default => null,
        };
        if ($items === null) {
            return null;
        }

        $keys = [];
        foreach ($items as $item) {
            $key = $item->optional ? null : $item->type->getLiteralString();
            if ($key === null) {
                return null;
            }

            $keys[] = $key;
        }

        return $keys;
    }
}
