<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Closure;

use function array_key_exists;
use function count;
use function in_array;
use function preg_match;
use function str_starts_with;
use function trim;

/**
 * Compares types as they are written in a report, where nothing else is left of them.
 *
 * Whatever it does not know for sure is not within the other type.
 */
final class TypeTextHelper
{
    private const string LIST = '/^(?:non-empty-)?list<(.+)>$/s';

    private const string ARRAY = '/^(?:non-empty-)?array<(.+)>$/s';

    private const string STRING = '/^(?:(?:(?:truthy|non-empty|lowercase|uppercase|numeric|non-decimal-int|literal)-)+string|string\(.*\)|class-string(?:<.*>)?)$/s';

    private const string INT = '/^(?:int\(-?\d+\)|(?:positive|negative|non-negative|non-positive)-int)$/';

    /**
     * @param Closure(list<string>, string): bool $isList whether the array below these keys is a list, given the type of its keys
     * @param list<string> $path
     */
    public static function isWithin(string $given, string $wanted, Closure $isList, array $path = []): bool
    {
        $options = TypeTextReader::split($wanted, separator: '|');
        foreach (TypeTextReader::split($given, separator: '|') as $member) {
            if (!self::isMember($member, $options, $isList, $path)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $options
     * @param Closure(list<string>, string): bool $isList
     * @param list<string> $path
     */
    private static function isMember(string $given, array $options, Closure $isList, array $path): bool
    {
        if (in_array($given, $options, strict: true) || in_array('mixed', $options, strict: true)) {
            return true;
        }

        $general = self::generalize($given);
        if (
            in_array($general, $options, strict: true)
            || in_array($general, ['int', 'string'], strict: true) && in_array('array-key', $options, strict: true)
        ) {
            return true;
        }

        // Classes are the only names with a capital.
        if (
            in_array('object', $options, strict: true)
            && preg_match('/^(?:enum\()?(?:stdClass|[A-Z][\w\\\\]*)(?:<.*>)?\)?$/s', $given) === 1
        ) {
            return true;
        }

        if ($given === 'array-key') {
            return in_array('int', $options, strict: true) && in_array('string', $options, strict: true);
        }

        foreach ($options as $option) {
            if (self::isArrayWithin($given, $option, $isList, $path)) {
                return true;
            }
        }

        return false;
    }

    private static function generalize(string $type): string
    {
        return match (true) {
            preg_match(self::STRING, $type) === 1 => 'string',
            preg_match(self::INT, $type) === 1 => 'int',
            preg_match('/^float\(.*\)$/', $type) === 1 => 'float',
            $type === 'true', $type === 'false' => 'bool',
            default => $type,
        };
    }

    /**
     * @param Closure(list<string>, string): bool $isList
     * @param list<string> $path
     */
    private static function isArrayWithin(string $given, string $wanted, Closure $isList, array $path): bool
    {
        // Nothing can be said about a single item of a list.
        $unknown = static fn(array $_, string $_key): bool => false;

        $item = TypeTextReader::match(self::LIST, $wanted);
        if ($item !== null) {
            if ($given === 'array{}') {
                return !str_starts_with($wanted, 'non-empty-');
            }

            if (str_starts_with($wanted, 'non-empty-') && !str_starts_with($given, 'non-empty-')) {
                return false;
            }

            $givenItem = TypeTextReader::match(self::LIST, $given);
            if ($givenItem !== null) {
                return self::isWithin($givenItem, $item, $unknown);
            }

            $parts = TypeTextReader::split(TypeTextReader::match(self::ARRAY, $given) ?? '', separator: ',');

            return (
                count($parts) === 2
                && self::generalize($parts[0]) === 'int'
                && $isList($path, $parts[0])
                && self::isWithin($parts[1], $item, $unknown)
            );
        }

        $wantedFields = TypeTextReader::getFields($wanted);
        $givenFields = TypeTextReader::getFields($given);
        if ($givenFields === null) {
            return false;
        }

        $parts = TypeTextReader::split(TypeTextReader::match(self::ARRAY, $wanted) ?? '', separator: ',');
        if (count($parts) === 2 && in_array($parts[0], ['array-key', 'string'], strict: true)) {
            foreach ($givenFields as $key => [$type]) {
                if (
                    $parts[0] === 'string' && !str_starts_with($key, "'")
                    || !self::isWithin($type, $parts[1], $isList, [...$path, trim($key, characters: "'")])
                ) {
                    return false;
                }
            }

            return true;
        }

        return $wantedFields !== null && self::areFieldsWithin($givenFields, $wantedFields, $isList, $path);
    }

    /**
     * @param array<string, array{string, bool}> $given
     * @param array<string, array{string, bool}> $wanted
     * @param Closure(list<string>, string): bool $isList
     * @param list<string> $path
     */
    private static function areFieldsWithin(array $given, array $wanted, Closure $isList, array $path): bool
    {
        foreach ($wanted as $key => [$_, $optional]) {
            if (!$optional && (!array_key_exists($key, $given) || $given[$key][1])) {
                return false;
            }
        }

        foreach ($given as $key => [$type]) {
            if (!array_key_exists($key, $wanted) || !self::isWithin($type, $wanted[$key][0], $isList, [
                ...$path,
                trim($key, characters: "'"),
            ])) {
                return false;
            }
        }

        return true;
    }
}
