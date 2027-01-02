<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;

use function array_slice;
use function in_array;
use function strtolower;

/**
 * Finds the jobs that a closure dispatches by the time it returns.
 *
 * A job is only dispatched once nothing holds on to the pending dispatch, so one that
 * is returned or put in a variable is not counted.
 */
final class PendingJobReader
{
    /** These run their closure right away, and do nothing with what it returns. */
    private const IMMEDIATE = ['chunk', 'chunkbyid', 'each', 'eachbyid', 'eachspread', 'tap'];

    private const CALLS = [
        NodeKind::FunctionCall,
        NodeKind::MethodCall,
        NodeKind::NullSafeMethodCall,
        NodeKind::StaticMethodCall,
    ];

    /** @return list<PendingJob> */
    public static function read(Node $closure, NodeAnalysisContext $context): array
    {
        $closure = self::unwrap($closure, $context);

        return match ($closure->kind) {
            NodeKind::Closure => self::visitChildren($closure, $context, isDropped: false),
            NodeKind::ArrowFunction => self::visit(self::getLast($closure, $context), $context, isDropped: false),
            default => [],
        };
    }

    /**
     * @param bool $isDropped Whether nobody gets what the closure returns.
     *
     * @return list<PendingJob>
     */
    private static function visit(?Node $node, NodeAnalysisContext $context, bool $isDropped): array
    {
        if (
            $node === null
            || in_array(
                $node->kind,
                [NodeKind::Closure, NodeKind::ArrowFunction, NodeKind::AnonymousClass],
                strict: true,
            )
        ) {
            return [];
        }

        if (in_array($node->kind, self::CALLS, strict: true)) {
            return self::visitCall(CallExpression::fromNode($context->source, $node), $context);
        }

        $jobs = self::visitChildren($node, $context, $isDropped);
        $isStatement = $node->kind === NodeKind::ExpressionStatement || $node->kind === NodeKind::Return && $isDropped;
        foreach ($isStatement ? $context->source->getChildren($node) : [] as $child) {
            $jobs = [...$jobs, ...PendingJobFactory::create($child, $context)];
        }

        return $jobs;
    }

    /** @return list<PendingJob> */
    private static function visitChildren(Node $node, NodeAnalysisContext $context, bool $isDropped): array
    {
        $jobs = [];
        foreach ($context->source->getChildren($node) as $child) {
            $jobs = [...$jobs, ...self::visit($child, $context, $isDropped)];
        }

        return $jobs;
    }

    /** @return list<PendingJob> */
    private static function visitCall(CallExpression $call, NodeAnalysisContext $context): array
    {
        $name = strtolower((string) $call->getName($context->source));
        // That one is looked at by itself.
        if ($name === 'transaction') {
            return [];
        }

        $jobs = self::visit($call->receiver, $context, isDropped: false);
        foreach ($call->arguments as $argument) {
            $value = self::unwrap($argument->value, $context);
            $isClosure = in_array($value->kind, [NodeKind::Closure, NodeKind::ArrowFunction], strict: true);
            if (!$isClosure || !in_array($name, self::IMMEDIATE, strict: true)) {
                $jobs = [...$jobs, ...self::visit($value, $context, isDropped: false)];

                continue;
            }

            if ($value->kind === NodeKind::Closure) {
                $jobs = [...$jobs, ...self::visitChildren($value, $context, isDropped: true)];

                continue;
            }

            $body = self::getLast($value, $context);
            $jobs = [
                ...$jobs,
                ...self::visit($body, $context, isDropped: true),
                ...($body === null ? [] : PendingJobFactory::create($body, $context)),
            ];
        }

        return $jobs;
    }

    private static function unwrap(Node $node, NodeAnalysisContext $context): Node
    {
        while (in_array($node->kind, [NodeKind::Expression, NodeKind::Parenthesized], strict: true)) {
            $child = $context->source->getChildren($node)[0] ?? null;
            if ($child === null) {
                break;
            }

            $node = $child;
        }

        return $node;
    }

    private static function getLast(Node $node, NodeAnalysisContext $context): ?Node
    {
        return array_slice($context->source->getChildren($node), offset: -1)[0] ?? null;
    }
}
