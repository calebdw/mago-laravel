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
 * Allows you to describe properties such as `$fillable`, `$table` and `$listen`
 * in another way than Laravel does.
 *
 * Mago wants the doc block types of a property to be identical, which even those
 * in the files that `php artisan make` creates are not.
 */
final class PropertyTypeFilter implements IssueFilterHook
{
    public function getCodes(): array
    {
        return ['incompatible-property-type'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $isFine = false;
        $declaredByLaravel = false;
        foreach ($context->issue->annotations as $annotation) {
            if ($annotation->kind === AnnotationKind::Primary) {
                $type = substr(
                    $context->contents,
                    $annotation->span->start,
                    $annotation->span->end - $annotation->span->start,
                );
                $isFine =
                    preg_match('/^(?:(?:non-empty-)?(?:array|list)\b|[\w\\\\-]+\[\]$|(?:class-)?string\b)/', $type)
                    === 1;

                continue;
            }

            $file = $annotation->file ?? '';
            $declaredByLaravel =
                $declaredByLaravel
                || str_contains($file, 'laravel/framework/src/Illuminate/')
                || str_contains($file, 'patches/laravel-')
                || str_contains($file, '@mago-extension/');
        }

        return $isFine && $declaredByLaravel ? IssueFilterDecision::Remove : IssueFilterDecision::Keep;
    }
}
