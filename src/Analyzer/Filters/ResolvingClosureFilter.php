<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;

use function class_exists;
use function interface_exists;
use function is_subclass_of;
use function preg_match;

/**
 * Allows `afterResolving(Kernel::class, fn (ConsoleKernel $kernel) => ...)`, which asks for the
 * class that the container has behind a contract.
 */
final class ResolvingClosureFilter implements IssueFilterHook
{
    private const PATTERN = '/::(?:callAfterResolving|afterResolving|resolving|extend)`: expected `\(*(?:callable|closure)\(([\w\\\\]+).*but (?:found|possibly received) `\(*closure\(([\w\\\\]+)/i';

    public function getCodes(): array
    {
        return ['invalid-argument', 'possibly-invalid-argument'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $matches = [];

        return preg_match(self::PATTERN, $context->issue->message, $matches) === 1
        && (interface_exists($matches[1]) || class_exists($matches[1]))
        && is_subclass_of($matches[2], $matches[1])
            ? IssueFilterDecision::Remove
            : IssueFilterDecision::Keep;
    }
}
