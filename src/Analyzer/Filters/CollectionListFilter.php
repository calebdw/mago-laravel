<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use CalebDW\MagoLaravel\Support\ListReader;
use CalebDW\MagoLaravel\Support\TypeTextHelper;
use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;
use Mago\Sdk\Reporting\AnnotationKind;

use function preg_match;

/**
 * Knows that `$posts->values()->all()` is a list, as the type of a collection cannot tell.
 */
final class CollectionListFilter implements IssueFilterHook
{
    private const string PATTERN = '/expected `(.*\blist<.+)`, but (?:found|got|received) `(.*\barray<(?:non-negative-)?int, .+)`/s';

    public function __construct(
        private readonly ListReader $lists,
    ) {}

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

        foreach ($context->issue->annotations as $annotation) {
            if ($annotation->kind !== AnnotationKind::Primary) {
                continue;
            }

            /** @param list<string> $path */
            $isList = fn(array $path, string $key): bool => $this->lists->isList(
                $context->contents,
                $annotation->span,
                $path,
                $key,
            );
            if (TypeTextHelper::isWithin($matches[2], $matches[1], $isList)) {
                return IssueFilterDecision::Remove;
            }
        }

        return IssueFilterDecision::Keep;
    }
}
