<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

use function count;
use function in_array;
use function strtolower;

/**
 * Names calls, and knows which methods of a collection number its items anew.
 */
final class CallHelper
{
    private const array MAKES_LIST = [
        'collapse',
        'flatmap',
        'flatten',
        'get',
        'keys',
        'pluck',
        'range',
        'shuffle',
        'times',
        'values',
    ];

    private const array KEEPS_LIST = [
        'append',
        'concat',
        'each',
        'load',
        'loadcount',
        'loadmissing',
        'makehidden',
        'makevisible',
        'map',
        'mapinto',
        'prepend',
        'push',
        'tap',
        'transform',
    ];

    /** Whether the call gives a collection with the keys of a list, or null if that is up to what it is called on. */
    public static function isList(Expr $expression): ?bool
    {
        $method = self::getMethod($expression);
        if (in_array($method, self::MAKES_LIST, strict: true)) {
            // The second argument of `pluck()` is what the keys are read from.
            return $method !== 'pluck' || $expression instanceof CallLike && count($expression->getRawArgs()) === 1;
        }

        return in_array($method, self::KEEPS_LIST, strict: true) ? null : false;
    }

    public static function getMethod(Expr $expression): ?string
    {
        return (
            $expression instanceof MethodCall
            || $expression instanceof NullsafeMethodCall
            || $expression instanceof StaticCall
        )
        && $expression->name instanceof Identifier
            ? strtolower($expression->name->name)
            : null;
    }

    public static function getFunction(Expr $expression): ?string
    {
        $name = $expression instanceof FuncCall && !$expression->isFirstClassCallable() ? $expression->name : null;

        return $name instanceof Name ? $name->toLowerString() : null;
    }
}
