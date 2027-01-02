<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Http\Request;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function in_array;
use function preg_match;
use function strcasecmp;
use function strtolower;
use function trim;
use function usort;

/**
 * Finds the request that the code around a call can already use, as `$request` or `$this`.
 */
final class RequestVariableHelper
{
    private const FUNCTIONS = [
        NodeKind::ArrowFunction,
        NodeKind::Closure,
        NodeKind::Method,
        NodeKind::Function,
    ];

    /** @param SourceFile $source The whole file, and not only the call. */
    public static function find(SourceFile $source, Span $call, Codebase $codebase): ?string
    {
        $hasVariable = true;
        $hasThis = true;
        foreach (self::getFunctions($source, $call) as $function) {
            $hint = $hasVariable ? self::findHint($source, $function) : null;
            if ($hint !== null) {
                return self::isRequest($source, $hint, $codebase) && !self::isChanged($source, $function)
                    ? '$request'
                    : null;
            }

            $hasThis = $hasThis && !self::isStatic($source, $function);
            $hasVariable = $hasVariable && self::seesOutside($source, $function);
            if ($function->kind === NodeKind::Method) {
                return $hasThis && self::isInRequest($source, $function, $codebase) ? '$this' : null;
            }
        }

        return null;
    }

    /** @return list<Node> The functions around the call, from the inside out. */
    private static function getFunctions(SourceFile $source, Span $call): array
    {
        $functions = [];
        foreach (self::FUNCTIONS as $kind) {
            foreach ($source->getNodes($kind) as $function) {
                if (!$function->span->contains($call)) {
                    continue;
                }

                $functions[] = $function;
            }
        }

        usort($functions, static fn(Node $a, Node $b): int => $b->span->start <=> $a->span->start);

        return $functions;
    }

    /** The type of the `$request` parameter, or the parameter itself if it has none. */
    private static function findHint(SourceFile $source, Node $function): ?Node
    {
        foreach ($source->getChildren($function) as $list) {
            if ($list->kind !== NodeKind::FunctionLikeParameterList) {
                continue;
            }

            foreach ($source->getChildren($list) as $parameter) {
                $variable = $source->getFirstDescendant($parameter, NodeKind::DirectVariable);
                if ($variable === null || $source->getText($variable) !== '$request') {
                    continue;
                }

                return $source->getFirstDescendant($parameter, NodeKind::Hint) ?? $parameter;
            }
        }

        return null;
    }

    private static function isRequest(SourceFile $source, Node $hint, Codebase $codebase): bool
    {
        $class = preg_match('/^[\w\\\\]+$/', trim($source->getText($hint))) === 1
            ? $source->getResolvedName($hint)?->name
            : null;

        return $class !== null && self::hasLaravelsUser($class, $codebase);
    }

    private static function isInRequest(SourceFile $source, Node $method, Codebase $codebase): bool
    {
        $class = null;
        foreach ($source->getAncestors($method) as $ancestor) {
            if (!in_array($ancestor->kind, [NodeKind::Class_, NodeKind::AnonymousClass], strict: true)) {
                continue;
            }

            $class = $ancestor;

            break;
        }

        $name = $class?->kind === NodeKind::Class_
            ? $source->getFirstDescendant($class, NodeKind::LocalIdentifier)
            : null;
        $resolved = $name === null ? null : $source->getResolvedName($name)?->name;

        // There is no user yet when the request is created.
        return (
            $resolved !== null
            && self::hasLaravelsUser($resolved, $codebase)
            && !self::isNamed($source, $method, '__construct')
        );
    }

    private static function hasLaravelsUser(string $class, Codebase $codebase): bool
    {
        $declaring = $codebase->getDeclaringMethod($class, 'user')?->identifier->class ?? '';

        return strcasecmp($declaring, Request::class) === 0;
    }

    private static function isNamed(SourceFile $source, Node $method, string $name): bool
    {
        foreach ($source->getChildren($method) as $child) {
            if ($child->kind === NodeKind::LocalIdentifier) {
                return strtolower($source->getText($child)) === $name;
            }
        }

        return false;
    }

    private static function isStatic(SourceFile $source, Node $function): bool
    {
        foreach ($source->getChildren($function) as $child) {
            if (
                in_array($child->kind, [NodeKind::Modifier, NodeKind::Keyword], strict: true)
                && strtolower($source->getText($child)) === 'static'
            ) {
                return true;
            }
        }

        return false;
    }

    /** Whether `$request` is the one from outside. */
    private static function seesOutside(SourceFile $source, Node $function): bool
    {
        if ($function->kind !== NodeKind::Closure) {
            return $function->kind === NodeKind::ArrowFunction;
        }

        foreach ($source->getChildren($function) as $child) {
            if (
                $child->kind === NodeKind::ClosureUseClause
                && preg_match('/\$request\b/', $source->getText($child)) === 1
            ) {
                return true;
            }
        }

        return false;
    }

    private static function isChanged(SourceFile $source, Node $function): bool
    {
        return preg_match('/\$request\s*=(?![=>])/', $source->getText($function)) === 1;
    }
}
