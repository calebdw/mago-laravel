<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Type;

/**
 * The `$users->map` in `$users->map->name`.
 */
final class CollectionProxy
{
    public function __construct(
        public readonly string $method,
        public readonly Type $value,
        public readonly Type $collection,
    ) {}
}
