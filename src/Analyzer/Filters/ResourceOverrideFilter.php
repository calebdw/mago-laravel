<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use Illuminate\Http\Resources\Json\JsonResource;
use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;

use function is_a;
use function preg_match;

/**
 * Allows `#[Override]` on `$resource`, which the analysis hides from Mago to give it a type.
 */
final class ResourceOverrideFilter implements IssueFilterHook
{
    public function getCodes(): array
    {
        return ['invalid-override-attribute'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $matches = [];
        $isResource =
            preg_match('/`([\w\\\\]+)::\$resource`/', $context->issue->message, $matches) === 1
            && is_a($matches[1], JsonResource::class, allow_string: true);

        return $isResource ? IssueFilterDecision::Remove : IssueFilterDecision::Keep;
    }
}
