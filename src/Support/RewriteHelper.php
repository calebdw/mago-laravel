<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\SourceFile;

/**
 * Attaches a rewrite to an issue, unless a comment would get lost in it.
 */
final class RewriteHelper
{
    /** @param list<TextEdit> $edits */
    public static function attach(Issue $issue, SourceFile $source, array $edits, Safety $safety = Safety::Safe): ?Issue
    {
        foreach ($edits as $edit) {
            if (self::hasComment($edit->span, $source)) {
                return null;
            }

            $issue = $issue->withEdit($edit->withSafety($safety));
        }

        return $issue;
    }

    public static function hasComment(Span $span, SourceFile $source): bool
    {
        foreach ($source->getTrivia() as $comment) {
            if ($comment->span->start < $span->end && $comment->span->end > $span->start) {
                return true;
            }
        }

        return false;
    }
}
