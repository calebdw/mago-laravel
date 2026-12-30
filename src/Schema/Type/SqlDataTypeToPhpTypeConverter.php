<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Schema\Type;

use function addcslashes;
use function array_map;
use function implode;
use function in_array;

final class SqlDataTypeToPhpTypeConverter implements DataTypeToPhpTypeConverter
{
    /** @inheritDoc */
    public function convert(string $type, array $options = [], array $values = []): string
    {
        return match ($type) {
            'CHAR',
            'CHARACTER',
            'VARCHAR',
            'CHARACTER VARYING',
            'TINYTEXT',
            'TEXT',
            'MEDIUMTEXT',
            'LONGTEXT',
            'CLOB',
            'BINARY',
            'VARBINARY',
            'DATE',
            'DATETIME',
            'TIMESTAMP',
            'TIME',
            'TINYBLOB',
            'BLOB',
            'MEDIUMBLOB',
            'JSON',
                => 'string',
            'BIT', 'TINYINT', 'SMALLINT', 'MEDIUMINT', 'INT', 'INTEGER', 'BIGINT' => in_array(
                'unsigned',
                $options,
                true,
            )
                    ? 'non-negative-int'
                    : 'int',
            'YEAR' => 'int|numeric-string',
            'DECIMAL', 'DEC', 'NUMERIC', 'FIXED', 'FLOAT', 'DOUBLE', 'DOUBLE PRECISION', 'REAL' => 'float',
            'BOOL', 'BOOLEAN' => 'bool',
            'ENUM' => $values === []
                ? 'string'
                : implode('|', array_map(
                    static fn(string $value): string => "'" . addcslashes($value, "'\\\\") . "'",
                    $values,
                )),
            default => 'mixed',
        };
    }
}
