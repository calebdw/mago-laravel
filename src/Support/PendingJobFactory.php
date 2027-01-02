<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Foundation\Bus\Dispatchable;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;

use function array_map;
use function count;
use function in_array;
use function ltrim;
use function strcasecmp;
use function strtolower;

/**
 * Reads `SendInvoice::dispatch(1)->onConnection('redis')` from the end to the start.
 */
final class PendingJobFactory
{
    /** @return list<PendingJob> Nothing when it is not a dispatch, or one that may do something else. */
    public static function create(Node $expression, NodeAnalysisContext $context): array
    {
        $afterCommit = null;
        $connection = null;
        $call = CallExpression::fromExpression($context->source, $expression);
        while ($call?->isMethod() === true) {
            $name = self::getName($call, $context);
            // Who knows what happens in there.
            if ($name === '' || in_array($name, ['afterresponse', 'when', 'unless', 'tap'], strict: true)) {
                return [];
            }

            if (in_array($name, ['aftercommit', 'beforecommit'], strict: true)) {
                $afterCommit ??= $name === 'aftercommit';
            }

            if (in_array($name, ['onconnection', 'allonconnection'], strict: true) && $connection === null) {
                $argument = $call->arguments[0] ?? null;
                $connection = $argument === null
                    ? null
                    : $context->analysis->getExpressionType($argument->value)?->getLiteralString();
                if ($connection === null) {
                    return [];
                }
            }

            $call = $call->receiver === null ? null : CallExpression::fromExpression($context->source, $call->receiver);
        }

        if ($call === null) {
            return [];
        }

        $span = ($call->member ?? $call->callee)->span;

        return array_map(
            static fn(string $class): PendingJob => new PendingJob(
                $class,
                $expression,
                $span,
                $afterCommit,
                $connection,
            ),
            self::getClasses($call, $context),
        );
    }

    /** @return list<string> */
    private static function getClasses(CallExpression $call, NodeAnalysisContext $context): array
    {
        $name = self::getName($call, $context);
        if ($call->isFunction()) {
            $argument = $name === 'dispatch' ? $call->arguments[0] ?? null : null;
            $types = $argument === null
                ? []
                : $context->analysis->getExpressionType($argument->value)->atomicTypes ?? [];

            return count($types) === 1 && $types[0] instanceof NamedObjectType ? [$types[0]->name] : [];
        }

        $class = $call->receiver === null ? null : $context->source->getResolvedName($call->receiver)?->name;
        if ($class === null || !in_array($name, ['dispatch', 'dispatchif', 'dispatchunless'], strict: true)) {
            return [];
        }

        $declaring = $context->codebase->getDeclaringMethod($class, $name)?->identifier->class ?? '';

        return strcasecmp($declaring, Dispatchable::class) === 0 ? [$class] : [];
    }

    private static function getName(CallExpression $call, NodeAnalysisContext $context): string
    {
        return strtolower(ltrim((string) $call->getName($context->source), characters: '\\'));
    }
}
