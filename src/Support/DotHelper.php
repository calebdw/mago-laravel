<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;

/**
 * Works out what `Arr::dot(['user' => ['name' => 'Ann']])` gives, which has the key `user.name`.
 */
final class DotHelper
{
    /**
     * @param Type $key The keys of the array.
     * @param Type $item The items of the array.
     *
     * @return array{Type, Type}|null The keys and the items of the result.
     */
    public static function getDotted(Type $key, Type $item): ?array
    {
        $keys = [];
        $items = [];
        foreach ($item->atomicTypes as $atomicType) {
            if (!$atomicType instanceof KeyedArrayType && !$atomicType instanceof ListType) {
                $keys[] = $key;
                $items[] = Type::fromAtomic($atomicType);

                continue;
            }

            $inner = ArrayHelper::getItem($atomicType);
            $dotted = $inner === null ? null : self::getDotted(Type::string(), $inner);
            if ($dotted === null) {
                return null;
            }

            $keys[] = Type::string();
            $items[] = $dotted[1];
            // An array without items is kept as it is.
            if (!$atomicType->nonEmpty) {
                $keys[] = $key;
                $items[] = ArrayHelper::createShape([]);
            }
        }

        $keys = ArrayHelper::unique($keys);
        $items = ArrayHelper::unique($items);

        return $keys === null || $items === null ? null : [$keys, $items];
    }
}
