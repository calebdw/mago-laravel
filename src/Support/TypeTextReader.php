<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use function in_array;
use function preg_match;
use function str_contains;
use function str_starts_with;
use function strlen;
use function trim;

/**
 * Takes the text of a type apart.
 */
final class TypeTextReader
{
    private const string SHAPE = '/^array\{(.*)\}$/s';

    /**
     * The type of each key of a shape and whether the key is optional, or null if it has others.
     *
     * @return ?array<string, array{string, bool}>
     */
    public static function getFields(string $type): ?array
    {
        $content = self::match(self::SHAPE, $type);
        if ($content === null || str_contains($content, '...')) {
            return null;
        }

        $fields = [];
        foreach (self::split($content, separator: ',') as $field) {
            $matches = [];
            if (preg_match('/^(\'[^\']*\'|\w+)(\??): (.+)$/s', $field, $matches) !== 1) {
                return null;
            }

            // A number would become an integer key.
            $fields[str_starts_with($matches[1], "'") ? $matches[1] : '#' . $matches[1]] = [
                $matches[3],
                $matches[2] === '?',
            ];
        }

        return $fields;
    }

    public static function match(string $pattern, string $type): ?string
    {
        $matches = [];

        return preg_match($pattern, $type, $matches) === 1 ? $matches[1] : null;
    }

    /** @return list<string> */
    public static function split(string $type, string $separator): array
    {
        $parts = [];
        $part = '';
        $depth = 0;
        $quoted = false;
        for ($i = 0, $length = strlen($type); $i < $length; $i++) {
            $character = $type[$i];
            $quoted = $character === "'" ? !$quoted : $quoted;
            $depth += match (true) {
                $quoted => 0,
                in_array($character, ['<', '{', '('], strict: true) => 1,
                in_array($character, ['>', '}', ')'], strict: true) => -1,
                default => 0,
            };

            if ($character === $separator && $depth === 0 && !$quoted) {
                $parts[] = trim($part);
                $part = '';
                continue;
            }

            $part .= $character;
        }

        $part = trim($part);

        return $part === '' ? $parts : [...$parts, $part];
    }
}
