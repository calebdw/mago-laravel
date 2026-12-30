<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;
use Mago\Sdk\Reporting\AnnotationKind;

use function preg_match;
use function str_contains;
use function substr;

/**
 * Allows a model to describe properties such as `$fillable` more precisely than
 * Laravel does.
 *
 * Mago wants the doc block types of a property to be identical, which even the
 * `list<string>` of Laravel's own application skeleton is not.
 */
final class ModelPropertyTypeFilter implements IssueFilterHook
{
    public function getCodes(): array
    {
        return ['incompatible-property-type'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $describesArray = false;
        $declaredByModel = false;
        foreach ($context->issue->annotations as $annotation) {
            if ($annotation->kind === AnnotationKind::Primary) {
                $type = substr(
                    $context->contents,
                    $annotation->span->start,
                    $annotation->span->end - $annotation->span->start,
                );
                $describesArray = preg_match('/^(?:(?:non-empty-)?(?:array|list)\b|[\w\\\\-]+\[\]$)/', $type) === 1;

                continue;
            }

            $file = $annotation->file ?? '';
            $declaredByModel =
                $declaredByModel
                || str_contains($file, 'Illuminate/Database/Eloquent/')
                || str_contains($file, '@mago-extension/');
        }

        return $describesArray && $declaredByModel ? IssueFilterDecision::Remove : IssueFilterDecision::Keep;
    }
}
