<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;

use function in_array;

/**
 * Follows what happens to a variable.
 */
final class VariableHelper
{
    /** Functions that leave the keys of an array out of order. */
    private const array SORTS = ['arsort', 'asort', 'natcasesort', 'natsort', 'uasort'];

    /**
     * What the variable is set to in the function.
     *
     * @return list<Expr> Empty when anything else may change it, such as `$items[3] = $item` or `unset($items[0])`.
     */
    public static function getValues(Node $function, string $name): array
    {
        $values = [];
        foreach ((new NodeFinder())->findInstanceOf([$function], Node::class) as $node) {
            if (self::isChange($node, $name)) {
                return [];
            }

            if ($node instanceof Assign && $node->var instanceof Variable && $node->var->name === $name) {
                $values[] = $node->expr;
            }
        }

        return $values;
    }

    /** Whether the node changes the variable in another way than by setting it. */
    private static function isChange(Node $node, string $name): bool
    {
        foreach (self::getTargets($node) as $target) {
            if ($node instanceof Assign && $target instanceof Variable) {
                continue;
            }

            while ($target instanceof Expr\ArrayDimFetch) {
                $target = $target->var;
            }

            if ($target instanceof Variable && $target->name === $name) {
                return true;
            }
        }

        return false;
    }

    /** @return array<?Node> What the node may change. */
    private static function getTargets(Node $node): array
    {
        return match ($node::class) {
            Node\Stmt\Unset_::class => $node->vars,
            Node\Stmt\Foreach_::class => [$node->valueVar, $node->keyVar, ...self::getReferred($node)],
            Node\ClosureUse::class, Expr\AssignRef::class => self::getReferred($node),
            Expr\FuncCall::class => self::getSorted($node),
            default => self::getAssigned($node),
        };
    }

    /** @return list<Node> */
    private static function getAssigned(Node $node): array
    {
        return (
            $node instanceof Assign || $node instanceof Expr\AssignOp || $node instanceof Node\Param ? [$node->var] : []
        );
    }

    /** @return list<Expr> */
    private static function getReferred(Expr\AssignRef|Node\Stmt\Foreach_|Node\ClosureUse $node): array
    {
        if ($node instanceof Expr\AssignRef) {
            return [$node->var, $node->expr];
        }

        if (!$node->byRef) {
            return [];
        }

        return [$node instanceof Node\ClosureUse ? $node->var : $node->expr];
    }

    /** @return list<Expr> */
    private static function getSorted(Expr\FuncCall $call): array
    {
        $argument = $call->getRawArgs()[0] ?? null;

        return (
            $argument instanceof Arg
            && $call->name instanceof Name
            && in_array($call->name->toLowerString(), self::SORTS, strict: true)
                ? [$argument->value]
                : []
        );
    }
}
