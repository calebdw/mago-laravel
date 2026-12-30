<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use BackedEnum;
use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Http\UploadedFile;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\IntegerType;
use Mago\Sdk\Analyzer\Type\IntegerTypeKind;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;

use function array_filter;
use function array_map;
use function array_values;
use function in_array;
use function is_a;
use function is_bool;
use function is_int;
use function is_numeric;
use function is_string;

/**
 * Turns the rules of a field into the type of its value.
 */
final class ValueTypes
{
    private const FILES = ['file', 'image', 'mimes', 'mimetypes', 'extensions', 'dimensions'];

    private const STRINGS = [
        'string',
        'ascii',
        'alpha',
        'lowercase',
        'uppercase',
        'hex_color',
        'timezone',
        'url',
        'uuid',
        'ulid',
    ];

    public function getType(RuleTokens $tokens): Type
    {
        $booleans = $this->getBooleans($tokens);

        return match (true) {
            $tokens->has(...self::FILES) => TypeParser::plainObject(UploadedFile::class),
            $tokens->has('in') && !$tokens->has('array') => $this->describeIn($tokens),
            $tokens->enum !== null => $this->describeEnum($tokens->enum),
            $tokens->has('integer', 'int') => Type::union($this->describeInt($tokens), TypeParser::numericString()),
            $tokens->has('numeric') => Type::union(Type::int(), Type::float(), TypeParser::numericString()),
            $booleans === [true, false] => Type::bool(),
            $booleans !== null => $this->describe($booleans),
            $tokens->has('list') => Type::list($this->describeItem($tokens)),
            $tokens->has('array') => Type::array(TypeParser::arrayKey(), $this->describeItem($tokens)),
            $tokens->has(...self::STRINGS) => Type::string(),
            default => Type::mixed(),
        };
    }

    private function describeIn(RuleTokens $tokens): Type
    {
        return $tokens->hasUnknownIn ? Type::mixed() : $this->describe($tokens->in);
    }

    /** @param class-string $enum */
    private function describeEnum(string $enum): Type
    {
        if (!is_a($enum, BackedEnum::class, allow_string: true)) {
            return Type::string();
        }

        $values = [];
        foreach ($enum::cases() as $case) {
            $values[] = $case->value;
            // A form sends `1` as `'1'`, and that passes as well.
            if (is_int($case->value)) {
                $values[] = (string) $case->value;
            }
        }

        return $values === [] ? Type::string() : $this->describe($values);
    }

    private function describeInt(RuleTokens $tokens): Type
    {
        [$min, $max] = [$tokens->min, $tokens->max];
        $refinement = match (true) {
            $min !== null && $max !== null && $min <= $max => new IntegerType(IntegerTypeKind::Range, $min, $max),
            $min !== null && $max === null => new IntegerType(IntegerTypeKind::From, $min),
            $min === null && $max !== null => new IntegerType(IntegerTypeKind::To, null, $max),
            default => new IntegerType(IntegerTypeKind::General),
        };

        return Type::fromAtomic(new ScalarType(ScalarTypeKind::Integer, $refinement));
    }

    /**
     * With `array`, Laravel checks `in` against each item, and `1` passes for `'1'`.
     */
    private function describeItem(RuleTokens $tokens): Type
    {
        if ($tokens->in === [] || $tokens->hasUnknownIn) {
            return Type::mixed();
        }

        $types = [];
        foreach ($tokens->in as $value) {
            if (!is_int($value) && !is_string($value)) {
                return Type::mixed();
            }

            $string = (string) $value;
            $types[] = Type::literalString($string);
            if (is_numeric($string)) {
                $types[] = (string) (int) $string === $string ? Type::literalInt((int) $string) : Type::float();
                $types[] = Type::float();
            }

            if ($string === '1') {
                $types[] = Type::true();
            }

            if ($string === '') {
                $types[] = Type::false();
                $types[] = Type::null();
            }
        }

        return TypeParser::union(...$types);
    }

    /** @return list<bool|int|string>|null */
    private function getBooleans(RuleTokens $tokens): ?array
    {
        $allowed = [];
        if ($tokens->has('boolean', 'bool')) {
            $allowed[] = $tokens->strict ? [true, false] : [true, false, 0, 1, '0', '1'];
        }

        if ($tokens->has('accepted')) {
            $allowed[] = [true, 1, '1', 'yes', 'on', 'true'];
        }

        if ($tokens->has('declined')) {
            $allowed[] = [false, 0, '0', 'no', 'off', 'false'];
        }

        $values = $allowed[0] ?? null;
        foreach ($allowed as $set) {
            $values = array_values(array_filter($values ?? [], static fn($value): bool => in_array(
                $value,
                $set,
                strict: true,
            )));
        }

        return $values;
    }

    /** @param list<mixed> $values */
    private function describe(array $values): Type
    {
        return TypeParser::union(...array_map(static fn(mixed $value): Type => match (true) {
            is_string($value) => Type::literalString($value),
            is_int($value) => Type::literalInt($value),
            is_bool($value) => $value ? Type::true() : Type::false(),
            default => Type::mixed(),
        }, $values));
    }
}
