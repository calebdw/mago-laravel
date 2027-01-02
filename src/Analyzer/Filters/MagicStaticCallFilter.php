<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;

use function method_exists;
use function preg_match;

/**
 * Accepts a `@method static` on an instance, such as `$builder->macro()`, when the class has a `__call()` for it.
 */
final class MagicStaticCallFilter implements IssueFilterHook
{
    public function getCodes(): array
    {
        return ['dynamic-static-method-call'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $matches = [];

        return preg_match('/magic static method `([\w\\\\]+)::/', $context->issue->message, $matches) === 1
        && method_exists($matches[1], '__call')
            ? IssueFilterDecision::Remove
            : IssueFilterDecision::Keep;
    }
}
