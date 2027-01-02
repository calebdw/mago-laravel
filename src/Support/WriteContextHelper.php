<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use ReflectionFunction;

use function function_exists;
use function in_array;
use function preg_match;
use function str_contains;

/**
 * Knows where PHP does not allow a `?->`, which is anywhere the result may be written to.
 */
final class WriteContextHelper
{
    private const array CHAIN = [
        NodeKind::Expression,
        NodeKind::Access,
        NodeKind::Call,
        NodeKind::ArrayAccess,
        NodeKind::PropertyAccess,
        NodeKind::NullSafePropertyAccess,
        NodeKind::MethodCall,
        NodeKind::NullSafeMethodCall,
    ];

    private const array ITEMS = [
        NodeKind::Expression,
        NodeKind::Array,
        NodeKind::List,
        NodeKind::ArrayElement,
        NodeKind::ValueArrayElement,
        NodeKind::KeyValueArrayElement,
    ];

    private const array WRITES = [
        NodeKind::ArrayAppend,
        NodeKind::ClassConstantAccess,
        NodeKind::ForeachKeyValueTarget,
        NodeKind::ForeachValueTarget,
        NodeKind::MethodPartialApplication,
        NodeKind::StaticMethodCall,
        NodeKind::StaticMethodPartialApplication,
        NodeKind::StaticPropertyAccess,
        NodeKind::UnaryPostfix,
        NodeKind::Unset,
    ];

    /** Takes the whole chain into account, so `c` in `$a->b->c = 1` when asked about `$a->b`. */
    public static function isWritten(Node $node, SourceFile $source): bool
    {
        [$node, $parent] = self::climb($node, self::CHAIN, $source, isFirst: true);
        if ($parent === null) {
            return false;
        }

        if (
            in_array($parent->kind, self::WRITES, strict: true)
            || $parent->kind === NodeKind::UnaryPrefix
            && preg_match('/^(?:&|\+\+|--)/', $source->getText($parent)) === 1
            || $parent->kind === NodeKind::Foreach
            && str_contains(
                $source->getText($source->getFirstDescendant($parent, NodeKind::ForeachTarget) ?? $node),
                '&',
            )
            || $parent->kind === NodeKind::PositionalArgument
            && SyntaxHelper::unwrap($node, $source)->kind !== NodeKind::MethodCall
            && self::isReference($parent, $source)
        ) {
            return true;
        }

        [$node, $parent] = self::climb($node, self::ITEMS, $source, isFirst: false);

        return (
            $parent?->kind === NodeKind::Assignment
            && $parent->span->start === $node->span->start
            || $parent?->kind === NodeKind::ForeachValueTarget
            || $parent?->kind === NodeKind::ForeachKeyValueTarget
        );
    }

    /**
     * @param list<NodeKind> $kinds
     *
     * @return array{Node, Node|null}
     */
    private static function climb(Node $node, array $kinds, SourceFile $source, bool $isFirst): array
    {
        $parent = $source->getParent($node);
        while (
            $parent !== null
            && in_array($parent->kind, $kinds, strict: true)
            && (!$isFirst || $parent->span->start === $node->span->start)
        ) {
            [$node, $parent] = [$parent, $source->getParent($parent)];
        }

        return [$node, $parent];
    }

    /** As in `end($user->posts)`. */
    private static function isReference(Node $argument, SourceFile $source): bool
    {
        $argument = $source->getParent($argument);
        $list = $argument === null ? null : $source->getParent($argument);
        $call = $list === null ? null : $source->getParent($list);
        if ($call?->kind !== NodeKind::FunctionCall) {
            return false;
        }

        $call = CallExpression::fromNode($source, $call);
        $name = (string) $call->getName($source);
        if (!function_exists($name)) {
            return false;
        }

        $parameters = (new ReflectionFunction($name))->getParameters();
        foreach ($call->arguments as $index => $candidate) {
            if ($candidate->node->id === $argument?->id) {
                return ($parameters[$index] ?? null)?->isPassedByReference() === true;
            }
        }

        return false;
    }
}
