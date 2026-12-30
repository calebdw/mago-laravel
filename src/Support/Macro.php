<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use ReflectionFunctionAbstract;

final class Macro
{
    public function __construct(
        /** @var class-string */
        public readonly string $class,
        public readonly ReflectionFunctionAbstract $function,
        /** Whether the caller gets itself back, as with a macro of the underlying query. */
        public readonly bool $forwarded = false,
    ) {}
}
