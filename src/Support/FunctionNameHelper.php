<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\SourceFile;

use function function_exists;
use function in_array;
use function ltrim;
use function preg_match;
use function preg_quote;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strrpos;
use function strtolower;
use function substr;

/**
 * Tells calls to Laravel's `now()` from those to a `now()` of your own, and writes such calls.
 */
final class FunctionNameHelper
{
    /** Which of these global functions is called, if any. */
    public static function find(CallExpression $call, SourceFile $source, string ...$functions): ?string
    {
        $written = $call->isFunction() ? $call->getName($source) : null;
        if ($written === null) {
            return null;
        }

        $resolved = $source->getResolvedName($call->callee);
        $name = strtolower(ltrim($resolved->name ?? $written, characters: '\\'));
        if (in_array($name, $functions, strict: true)) {
            return $name;
        }

        $short = strtolower($written);

        return in_array($short, $functions, strict: true)
        && $resolved !== null
        && !$resolved->imported
        && !self::isDeclared($name, $short, $source)
            ? $short
            : null;
    }

    /** Writes a global function the way the call at hand is written. */
    public static function write(string $function, CallExpression $call, SourceFile $source): string
    {
        $written = (string) $call->getName($source);
        $resolved = $source->getResolvedName($call->callee)->name ?? '';
        $separator = strrpos($resolved, needle: '\\');
        $namespace = $separator === false || $call->isStaticMethod()
            ? ''
            : substr($resolved, offset: 0, length: $separator + 1);

        return str_starts_with($written, needle: '\\') || self::isShadowed($function, $namespace, $source)
            ? '\\' . $function
            : $function;
    }

    /** Whether the bare name means something else in this file. */
    public static function isShadowed(string $function, string $namespace, SourceFile $source): bool
    {
        $name = preg_quote($function, delimiter: '/');
        $matches = [];
        if (
            $namespace === ''
            && preg_match('/^(?:<\?php)?\s*namespace\s+([\w\\\\]+)\s*[;{]/mi', $source->contents, $matches) === 1
        ) {
            $namespace = ($matches[1] ?? '') . '\\';
        }

        return (
            $namespace !== ''
            && self::isDeclared($namespace . $function, $function, $source)
            || preg_match('/^\s*use\s+function\s[^;]*[\\\\\s]' . $name . '\s*[,;}]/mi', $source->contents) === 1
            && preg_match('/^\s*use\s+function\s+\\\\?' . $name . '\s*;/mi', $source->contents) !== 1
        );
    }

    private static function isDeclared(string $name, string $short, SourceFile $source): bool
    {
        return (
            str_contains($name, '\\')
            && strlen($name) > strlen($short)
            && (
                function_exists($name)
                || preg_match(
                    '/^\s*function\s+&?\s*' . preg_quote($short, delimiter: '/') . '\s*\(/mi',
                    $source->contents,
                ) === 1
            )
        );
    }
}
