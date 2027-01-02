<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function class_basename;
use function preg_match;
use function preg_quote;
use function strpos;
use function substr;

/**
 * Writes the `use SerializesModels;` that a class still needs.
 */
final class TraitUseFixer
{
    public static function add(SourceFile $source, Node $class, string $trait): ?TextEdit
    {
        $header = $class->span->start;
        $firstMember = null;
        foreach ($source->getChildren($class) as $child) {
            if ($child->kind === NodeKind::ClassLikeMember) {
                $firstMember = $child;

                break;
            }

            $header = $child->span->end;
        }

        $brace = strpos($source->contents, needle: '{', offset: $header);
        if ($brace === false || $brace >= $class->span->end) {
            return null;
        }

        $isImported = preg_match('/^use\s+' . preg_quote($trait, delimiter: '/') . '\s*;/m', $source->contents) === 1;
        $line = "\n    use " . ($isImported ? class_basename($trait) : '\\' . $trait) . ';';
        $isFirst = $firstMember !== null && $source->getFirstDescendant($firstMember, NodeKind::TraitUse) === null;
        $isOnNewLine = preg_match('/^\s*\n/', substr($source->contents, $brace + 1, length: 200)) === 1;

        return TextEdit::insert($brace + 1, $line . ($isFirst || !$isOnNewLine ? "\n" : ''));
    }
}
