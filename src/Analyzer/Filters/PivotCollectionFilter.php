<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;

use function class_exists;
use function is_a;
use function preg_match;
use function preg_replace;

/**
 * Accepts `$user->roles` as a collection of roles, as a pivot is only something they have on top.
 */
final class PivotCollectionFilter implements IssueFilterHook
{
    private const string PATTERN = '/expected `([\w\\\\]+)<([^`]+)>`, but (?:found|got|received) `([\w\\\\]+)<([^`]+)>`/';

    public function getCodes(): array
    {
        return ['invalid-argument', 'invalid-property-assignment-value', 'invalid-return-statement'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $matches = [];
        if (preg_match(self::PATTERN, $context->issue->message, $matches) !== 1) {
            return IssueFilterDecision::Keep;
        }

        $items = preg_replace('/&object\{[^{}]*\}/', replacement: '', subject: $matches[4]);

        return $items !== $matches[4]
        && $items === $matches[2]
        && class_exists($matches[1])
        && is_a($matches[3], $matches[1], allow_string: true)
            ? IssueFilterDecision::Remove
            : IssueFilterDecision::Keep;
    }
}
