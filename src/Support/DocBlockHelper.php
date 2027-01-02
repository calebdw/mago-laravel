<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\SourceFile;
use Mago\Sdk\Syntax\TriviaKind;

use function explode;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function sprintf;
use function str_contains;
use function strcasecmp;
use function strlen;
use function strrpos;
use function substr;
use function substr_count;
use function trim;

/**
 * Adds types to a docblock, whether there is one already or not.
 */
final class DocBlockHelper
{
    /** What is in the docblock, or nothing at all when there is none. */
    public static function getText(Node $node, SourceFile $source): string
    {
        $comment = ClassSyntaxHelper::getDocBlock($node, $source);

        return $comment === null ? '' : $source->getText($comment->span);
    }

    /** PHP and Mago only read one of them, so there should not be a second one behind the attributes. */
    public static function hasOther(Node $node, SourceFile $source): bool
    {
        foreach ($source->getTrivia() as $comment) {
            if (
                $comment->kind === TriviaKind::DocBlockComment
                && $comment->span->start >= $node->span->start
                && $comment->span->end <= $node->span->end
                && preg_match('/\bfunction\b/', $source->getText(new Span($node->span->start, $comment->span->start)))
                    !== 1
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Writes `@return HasMany<Post, $this>`, in place of a `@return HasMany` or an older `@return HasMany<Post>`.
     *
     * @return string|null Null when the docblock has a type of its own already.
     */
    public static function setReturn(string $text, string $class, string $arguments, string $indent): ?string
    {
        return self::set($text, 'return', variable: '', class: $class, arguments: $arguments, indent: $indent);
    }

    /** @param string $variable With the dollar sign. */
    public static function setParameter(
        string $text,
        string $variable,
        string $class,
        string $arguments,
        string $indent,
    ): ?string {
        return self::set($text, 'param', $variable, $class, $arguments, $indent);
    }

    /** Puts a tag below what is there, but parameters go above the return type. */
    public static function add(string $text, string $tag, string $indent): string
    {
        if ($text === '') {
            return "/** {$tag} */";
        }

        $prefix = "\n{$indent} *";
        if (substr_count($text, needle: "\n") === 0) {
            $text = sprintf('/**%s %s%s/', $prefix, trim(substr($text, offset: 3, length: -2)), $prefix);
        }

        $matches = [];
        if (
            preg_match('/^@param/', $tag) === 1
            && preg_match('/\R[ \t]*\*[ \t]*@return\b/', $text, $matches, PREG_OFFSET_CAPTURE) === 1
        ) {
            $offset = $matches[0][1];

            return substr($text, offset: 0, length: $offset) . "{$prefix} {$tag}" . substr($text, $offset);
        }

        $hasTags = preg_match('/^[ \t]*\*[ \t]*@/m', $text) === 1;
        $body = (string) preg_replace('/(?:\s*\R[ \t]*\*?[ \t]*)*\s*\*\/$/D', replacement: '', subject: $text);

        return $body . ($hasTags || $body === '/**' ? '' : $prefix) . "{$prefix} {$tag}{$prefix}/";
    }

    public static function getIndent(Node $node, SourceFile $source): string
    {
        $before = substr($source->contents, offset: 0, length: $node->span->start);
        $line = strrpos($before, needle: "\n");
        $matches = [];
        preg_match('/^[ \t]*/', substr($before, $line === false ? 0 : $line + 1), $matches);

        return $matches[0] ?? '';
    }

    public static function createEdit(Node $node, string $text, SourceFile $source): TextEdit
    {
        $comment = ClassSyntaxHelper::getDocBlock($node, $source);

        return $comment === null
            ? TextEdit::insert($node->span->start, $text . "\n" . self::getIndent($node, $source))
            : TextEdit::replace($comment->span, $text);
    }

    private static function set(
        string $text,
        string $tag,
        string $variable,
        string $class,
        string $arguments,
        string $indent,
    ): ?string {
        $type = "{$class}<{$arguments}>";
        $name = $variable === '' ? '' : preg_quote($variable, delimiter: '/') . '\b';
        if (preg_match("/@(?:phpstan-|psalm-)?{$tag}\\b[^\n]*{$name}/", $text) !== 1) {
            return self::add($text, trim("@{$tag} {$type} {$variable}"), $indent);
        }

        $matches = [];
        $end = $name === '' ? '(?=\s|$)' : "(?=\s+{$name})";
        if (
            preg_match("/@(?:phpstan-|psalm-){$tag}\\b/", $text) === 1
            || preg_match("/@{$tag}\\s+\\K([\\w\\\\]+)(?:<([^<>,]*)>)?{$end}/", $text, $matches, PREG_OFFSET_CAPTURE)
                !== 1
        ) {
            return null;
        }

        [$old, $offset] = $matches[0];
        $first = explode(separator: ',', string: $arguments)[0];
        $argument = trim($matches[2][0] ?? '');
        if (
            !self::isSame($matches[1][0] ?? '', $class)
            || str_contains($old, '<') && (!self::isSame($argument, $first) || $argument === $arguments)
        ) {
            return null;
        }

        return substr($text, offset: 0, length: $offset) . $type . substr($text, $offset + strlen($old));
    }

    /** Older docblocks tend to have the full name. */
    private static function isSame(string $a, string $b): bool
    {
        return strcasecmp(ImportHelper::getShortName($a), ImportHelper::getShortName($b)) === 0;
    }
}
