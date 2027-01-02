<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use ReflectionClass;

use function class_exists;
use function interface_exists;
use function method_exists;
use function str_starts_with;

/**
 * Tells whether a method does what Laravel says it does, or is one of your own.
 */
final class FrameworkMethodHelper
{
    public static function areUntouched(string $class, string ...$methods): bool
    {
        foreach ($methods as $method) {
            if (!method_exists($class, $method) || self::isOverridden($class, $method)) {
                return false;
            }
        }

        return true;
    }

    public static function isOverridden(string $class, string ...$methods): bool
    {
        if (!class_exists($class) && !interface_exists($class)) {
            return false;
        }

        $reflection = new ReflectionClass($class);
        foreach ($methods as $method) {
            if (
                $reflection->hasMethod($method)
                && !str_starts_with($reflection->getMethod($method)->getDeclaringClass()->getName(), 'Illuminate\\')
            ) {
                return true;
            }
        }

        return false;
    }
}
