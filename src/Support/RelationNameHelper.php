<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;

use function array_unique;
use function array_values;
use function explode;
use function is_string;
use function preg_replace;

/**
 * Reads the relations in `'posts'` and `['posts.comments', 'invoices' => fn() => ...]`.
 */
final class RelationNameHelper
{
    /** @return list<string> */
    public static function read(?Type $type): array
    {
        return array_values(array_unique([...self::readStrings($type), ...self::readItems($type)]));
    }

    /** Drops the columns of `posts:id`, and the name in `posts as total`. */
    public static function clean(string $name): string
    {
        return (string) preg_replace('/\s+as\s.*$/i', replacement: '', subject: self::withoutColumns($name));
    }

    /** @return list<string> */
    private static function readStrings(?Type $type, string $prefix = ''): array
    {
        $names = [];
        foreach (LiteralHelper::getStrings($type) as $name) {
            $names[] = $prefix . self::withoutColumns($name);
        }

        return $names;
    }

    /** @return list<string> */
    private static function readItems(?Type $type, string $prefix = ''): array
    {
        $names = [];
        foreach ($type->atomicTypes ?? [] as $atomicType) {
            $items = match (true) {
                $atomicType instanceof KeyedArrayType => $atomicType->knownItems ?? [],
                $atomicType instanceof ListType => $atomicType->knownElements ?? [],
                default => [],
            };
            foreach ($items as $item) {
                $key = $item instanceof ArrayItem && $item->key->constant === null ? $item->key->value : null;
                if (!is_string($key)) {
                    $names = [...$names, ...self::readStrings($item->type, $prefix)];

                    continue;
                }

                $name = $prefix . self::withoutColumns($key);
                $names = [...$names, $name, ...self::readItems($item->type, $name . '.')];
            }
        }

        return $names;
    }

    /** Drops the columns of `posts:id,title`. */
    private static function withoutColumns(string $name): string
    {
        return explode(':', $name, limit: 2)[0];
    }
}
