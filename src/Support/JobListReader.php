<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallArgument;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;

use function array_slice;
use function in_array;

/**
 * Finds the jobs in `[new First(), [new Second(), new Third()]]`, and in variables that hold them.
 */
final class JobListReader
{
    private const WRAPPERS = [
        NodeKind::Expression,
        NodeKind::Parenthesized,
        NodeKind::ArrayElement,
        NodeKind::ValueArrayElement,
        NodeKind::KeyValueArrayElement,
        NodeKind::VariadicArrayElement,
    ];

    /** @return list<array{string, Span}> The class of each job, and where it is. */
    public static function read(CallArgument $argument, NodeAnalysisContext $context): array
    {
        $jobs = [];
        $nodes = self::findItems($argument->value, $context);
        foreach ($context->analysis->getMultipleExpressionTypes($nodes) as $index => $type) {
            $span = $nodes[$index]->span ?? $argument->value->span;
            foreach (self::findClasses($type) as $class) {
                $jobs[] = [$class, $span];
            }
        }

        return $jobs;
    }

    /** @return list<Node> */
    private static function findItems(Node $node, NodeAnalysisContext $context): array
    {
        // The value comes after the key.
        $last = array_slice($context->source->getChildren($node), offset: -1)[0] ?? null;
        if ($last !== null && in_array($node->kind, self::WRAPPERS, strict: true)) {
            $items = self::findItems($last, $context);

            // Mago has the type of the expression itself.
            return $node->kind === NodeKind::Expression && $items === [$last] ? [$node] : $items;
        }

        if (!in_array($node->kind, [NodeKind::Array, NodeKind::LegacyArray], strict: true)) {
            return [$node];
        }

        $items = [];
        foreach ($context->source->getChildren($node) as $child) {
            if ($child->kind !== NodeKind::ArrayElement) {
                continue;
            }

            $items = [...$items, ...self::findItems($child, $context)];
        }

        return $items;
    }

    /** @return list<string> */
    private static function findClasses(?Type $type): array
    {
        $classes = [];
        foreach ($type->atomicTypes ?? [] as $atomicType) {
            $item = ArrayHelper::getItem($atomicType);
            if ($item !== null) {
                $classes = [...$classes, ...self::findClasses($item)];

                continue;
            }

            if ($atomicType instanceof NamedObjectType) {
                $classes[] = $atomicType->name;
            }
        }

        return $classes;
    }
}
