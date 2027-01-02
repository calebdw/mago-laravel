<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Argument;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;

use function count;
use function explode;
use function is_array;
use function is_string;

/**
 * Reads the keys and paths a call is given.
 */
final class ArgumentHelper
{
    /**
     * The paths a key like `'user.name'` or `['user', 'name']` may stand for, in segments.
     *
     * A segment that is not written out is given by its type. The path of `null`
     * is empty, as that reads the whole thing. One that is only null at times is
     * most likely checked before, which Mago forgets after another call.
     *
     * @return list<list<string|Type>>|null Null when one of them is not known.
     */
    public static function getPaths(?Argument $key): ?array
    {
        $types = $key->type->atomicTypes ?? [];
        if (count($types) === 1 && self::isNull($types[0])) {
            return [[]];
        }

        $paths = [];
        foreach ($types as $atomicType) {
            $isList = $atomicType instanceof ListType || $atomicType instanceof KeyedArrayType;
            $segment = $isList ? self::getSegments($atomicType) : self::getSegment(Type::fromAtomic($atomicType));
            if ($segment === null) {
                return null;
            }

            $paths[] = match (true) {
                is_array($segment) => $segment,
                is_string($segment) => explode('.', $segment),
                default => [$segment],
            };
        }

        return $paths === [] ? null : $paths;
    }

    private static function isNull(AtomicType $type): bool
    {
        return $type instanceof SimpleAtomicType && $type->kind === SimpleAtomicTypeKind::Null;
    }

    /** @return list<string|Type>|null */
    private static function getSegments(ListType|KeyedArrayType $path): ?array
    {
        $segments = [];
        foreach (ArrayHelper::isSealed($path) ? ArrayHelper::getKnownItems($path) : [] as $item) {
            $segment = $item->optional ? null : self::getSegment($item->type);
            if ($segment === null) {
                return null;
            }

            $segments[] = $segment;
        }

        return $segments === [] ? null : $segments;
    }

    private static function getSegment(Type $key): string|Type|null
    {
        $literal = $key->getLiteralString() ?? $key->getLiteralInt();
        if ($literal !== null) {
            return (string) $literal;
        }

        foreach ($key->atomicTypes as $atomicType) {
            $kind = $atomicType instanceof ScalarType ? $atomicType->kind : null;
            if ($kind !== ScalarTypeKind::Integer && $kind !== ScalarTypeKind::String) {
                return null;
            }
        }

        return $key;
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
