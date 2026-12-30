<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Type;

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
}
