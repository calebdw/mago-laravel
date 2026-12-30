<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Schema\Type;

use function addcslashes;
use function array_map;
use function implode;
use function in_array;

final class PostgresDataTypeToPhpTypeConverter implements DataTypeToPhpTypeConverter
{
    public const string OPTION_ARRAY = 'array';

    public const string TYPE_ENUM = 'enum';

    /** @inheritDoc */
    public function convert(string $type, array $options = [], array $values = []): string
    {
        if (in_array(self::OPTION_ARRAY, $options, true)) {
            return 'string';
        }

        return match ($type) {
            'int2', 'int4', 'int8', 'oid' => 'int',
            'float4', 'float8', 'numeric' => 'float',
            'bool' => 'bool',
            self::TYPE_ENUM => $values === []
                ? 'string'
                : implode('|', array_map(
                    static fn(string $value): string => "'" . addcslashes($value, "'\\\\") . "'",
                    $values,
                )),
            default => 'string',
        };
    }
}
