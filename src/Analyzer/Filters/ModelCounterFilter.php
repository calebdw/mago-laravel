<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;

use function preg_match;

/**
 * Allows `$post->increment('likes')`, as a model passes the call on to its own protected method.
 */
final class ModelCounterFilter implements IssueFilterHook
{
    private const string PATTERN = '/protected method `Illuminate\\\\Database\\\\Eloquent\\\\Model::(?:in|de)crement(?:quietly)?`/i';

    public function getCodes(): array
    {
        return ['invalid-method-access'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        return preg_match(self::PATTERN, $context->issue->message) === 1
            ? IssueFilterDecision::Remove
            : IssueFilterDecision::Keep;
    }
}
