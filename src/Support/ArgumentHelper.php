<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Argument;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;

use function implode;
use function str_contains;

/**
 * Reads the keys and paths a call is given.
 */
final class ArgumentHelper
{
    /** As `data_get()` also takes `['user', 'name']`. */
    public static function getPath(?Argument $key): ?string
    {
        $literal = $key?->type?->getLiteralString() ?? $key?->type?->getLiteralInt();
        if ($literal !== null) {
            return (string) $literal;
        }

        $segments = LiteralHelper::getList($key?->type);

        return $segments === null || $segments === [] || str_contains(implode('', $segments), '.')
            ? null
            : implode('.', $segments);
    }

    /**
     * The keys in `only('id', 'title')` or `only(['id', 'title'])`.
     *
     * @param list<Argument> $arguments
     *
     * @return list<string>|null Null when one of them is not known.
     */
    public static function getKeys(array $arguments): ?array
    {
        $list = $arguments[0]->type?->atomicTypes[0] ?? null;
        if ($list instanceof ListType || $list instanceof KeyedArrayType) {
            return LiteralHelper::getKeys($arguments[0]->type);
        }

        $keys = [];
        foreach ($arguments as $argument) {
            $key = $argument->type?->getLiteralString() ?? $argument->type?->getLiteralInt();
            if ($key === null || $argument->unpacked) {
                return null;
            }

            $keys[] = (string) $key;
        }

        return $keys;
    }
}
