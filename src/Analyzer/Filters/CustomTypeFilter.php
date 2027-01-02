<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use CalebDW\MagoLaravel\Support\CustomTypeHelper;
use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;

use function implode;
use function preg_match;

/**
 * Allows `builder-of<Post>` and the like in PHPDocs, which Mago takes for missing classes.
 */
final class CustomTypeFilter implements IssueFilterHook
{
    private const string PATTERN = '/[(`\\\\](?:' . CustomTypeHelper::PATTERN . ')[)`]/';

    public function getCodes(): array
    {
        return [
            'docblock-type-mismatch',
            'invalid-argument',
            'invalid-array-element-key',
            'invalid-iterator',
            'invalid-method-access',
            'invalid-parameter-default-value',
            'invalid-property-access',
            'invalid-property-assignment-value',
            'invalid-return-statement',
            'less-specific-argument',
            'less-specific-nested-argument-type',
            'less-specific-nested-return-statement',
            'less-specific-return-statement',
            'mismatched-array-index',
            'non-existent-class-like',
            'possibly-invalid-argument',
        ];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $messages = [$context->issue->message];
        foreach ($context->issue->annotations as $annotation) {
            $messages[] = $annotation->message ?? '';
        }

        return preg_match(self::PATTERN, implode("\n", $messages)) === 1
            ? IssueFilterDecision::Remove
            : IssueFilterDecision::Keep;
    }
}
