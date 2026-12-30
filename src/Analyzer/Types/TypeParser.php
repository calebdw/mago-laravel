<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Types;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Analyzer\Type\StringCasing;
use Mago\Sdk\Analyzer\Type\StringLiteralKind;
use Mago\Sdk\Analyzer\Type\StringType;

use function array_map;
use function count;
use function preg_match_all;
use function stripslashes;
use function substr;

/**
 * Reads the type strings the schema layer describes columns with.
 */
final class TypeParser
{
    public static function parse(string $type): Type
    {
        $matches = [];
        preg_match_all("/'(?:[^'\\\\]|\\\\.)*'|[^|]+/", $type, $matches);

        return self::union(...array_map(self::parseMember(...), $matches[0]));
    }

    public static function union(Type ...$types): Type
    {
        return match (count($types)) {
            0 => Type::mixed(),
            1 => $types[0],
            default => Type::union(...$types),
        };
    }

    public static function nullable(Type $type): Type
    {
        return Type::union($type, Type::null());
    }

    /** An object without type parameters, which `Type::namedObject()` would show as `Name<>`. */
    public static function plainObject(string $class): Type
    {
        return Type::fromAtomic(new NamedObjectType($class, null, null, false, false, null, false));
    }

    public static function arrayKey(): Type
    {
        return Type::fromAtomic(new ScalarType(ScalarTypeKind::ArrayKey));
    }

    public static function numericString(): Type
    {
        return Type::fromAtomic(
            new ScalarType(
                ScalarTypeKind::String,
                new StringType(StringLiteralKind::General, null, true, false, true, false, StringCasing::Unspecified),
            ),
        );
    }

    private static function parseMember(string $type): Type
    {
        if ($type[0] === "'") {
            return Type::literalString(stripslashes(substr($type, 1, -1)));
        }

        return match ($type) {
            'int', 'integer' => Type::int(),
            'non-negative-int' => Type::nonNegativeInt(),
            'string' => Type::string(),
            'numeric-string' => self::numericString(),
            'float' => Type::float(),
            'bool' => Type::bool(),
            'null' => Type::null(),
            default => Type::mixed(),
        };
    }
}
