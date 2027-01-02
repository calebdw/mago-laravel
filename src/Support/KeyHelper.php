<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\IntegerType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\StringType;
use Stringable;

use function count;
use function is_a;

/**
 * Knows what PHP makes of a value that is used as an array key, as `keyBy('status')` does.
 */
final class KeyHelper
{
    /**
     * The type of an array key made from a value. PHP turns numeric strings
     * into integers, but only a string known to be numeric is worth that doubt.
     * It makes an empty string of null, which an integer has no place for.
     */
    public static function fromValue(?Type $value): Type
    {
        $keys = [];
        $kinds = [];
        foreach ($value->atomicTypes ?? [] as $atomicType) {
            $key = self::getKey($atomicType);
            if ($key === null) {
                return TypeParser::arrayKey();
            }

            $keys[] = $key;
            $kinds[self::isInt($key) ? 'int' : 'string'] = true;
        }

        if (count($kinds) > 1) {
            return TypeParser::arrayKey();
        }

        return ArrayHelper::unique($keys) ?? TypeParser::arrayKey();
    }

    public static function isInt(Type $key): bool
    {
        foreach ($key->atomicTypes as $type) {
            if (!$type instanceof ScalarType || $type->kind !== ScalarTypeKind::Integer) {
                return false;
            }
        }

        return true;
    }

    private static function getKey(AtomicType $value): ?Type
    {
        $refinement = $value instanceof ScalarType ? $value->refinement : null;

        return match (true) {
            $refinement instanceof IntegerType,
            $refinement instanceof StringType && !$refinement->numeric,
                => Type::fromAtomic($value),
            $value instanceof ScalarType && $value->kind === ScalarTypeKind::Boolean => Type::int(),
            $value instanceof SimpleAtomicType && $value->kind === SimpleAtomicTypeKind::Null,
            $value instanceof NamedObjectType && is_a($value->name, Stringable::class, allow_string: true),
                => Type::string(),
            default => null,
        };
    }
}
