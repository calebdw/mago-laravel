<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use Mago\Sdk\Syntax\Trivia;
use Mago\Sdk\Syntax\TriviaKind;

use function count;
use function ltrim;
use function preg_match;
use function strcasecmp;
use function strlen;
use function strrpos;
use function substr;
use function trim;

/**
 * Reads a class and its members from the code alone.
 */
final class ClassSyntaxHelper
{
    public static function getName(Node $class, SourceFile $source): ?Node
    {
        return self::getChild($class, NodeKind::LocalIdentifier, $source);
    }

    /** The full name of the class it extends. */
    public static function getParent(Node $class, SourceFile $source): ?string
    {
        $extends = self::getChild($class, NodeKind::Extends, $source);
        $name = $extends === null ? null : self::getChild($extends, NodeKind::Identifier, $source);
        $resolved = $name === null ? null : $source->getResolvedName($name)?->name;

        return $resolved === null ? null : ltrim($resolved, characters: '\\');
    }

    public static function getMethod(Node $class, string $name, SourceFile $source): ?Node
    {
        foreach (self::getMembers($class, NodeKind::Method, $source) as $method) {
            $identifier = self::getChild($method, NodeKind::LocalIdentifier, $source);
            if ($identifier !== null && strcasecmp($source->getText($identifier), $name) === 0) {
                return $method;
            }
        }

        return null;
    }

    /** @return list<Node> */
    public static function getMembers(Node $class, NodeKind $kind, SourceFile $source): array
    {
        $members = [];
        foreach ($source->getChildren($class) as $member) {
            $child = $member->kind === NodeKind::ClassLikeMember ? $source->getChildren($member)[0] ?? null : null;
            if ($child?->kind === $kind) {
                $members[] = $child;
            }
        }

        return $members;
    }

    public static function getChild(Node $node, NodeKind $kind, SourceFile $source): ?Node
    {
        foreach ($source->getChildren($node) as $child) {
            if ($child->kind === $kind) {
                return $child;
            }
        }

        return null;
    }

    /** The return type of a method, when it is a single class. */
    public static function getReturnHint(Node $method, SourceFile $source): ?Node
    {
        $return = self::getChild($method, NodeKind::FunctionLikeReturnTypeHint, $source);
        $hint = $return === null ? null : self::getChild($return, NodeKind::Hint, $source);

        return $hint !== null && self::getChild($hint, NodeKind::Identifier, $source) !== null ? $hint : null;
    }

    /** What a method returns, when there is nothing else in it. */
    public static function getOnlyReturn(Node $method, SourceFile $source): ?Node
    {
        $body = self::getChild($method, NodeKind::MethodBody, $source);
        $block = $body === null ? null : self::getChild($body, NodeKind::Block, $source);
        $statements = $block === null ? [] : $source->getChildren($block);
        $return = count($statements) === 1 ? self::getChild($statements[0], NodeKind::Return, $source) : null;

        return $return === null ? null : self::getChild($return, NodeKind::Expression, $source);
    }

    public static function getDocBlock(Node $node, SourceFile $source): ?Trivia
    {
        foreach ($source->getTrivia() as $comment) {
            if (
                $comment->kind === TriviaKind::DocBlockComment
                && $comment->span->end <= $node->span->start
                && trim($source->getText(new Span($comment->span->end, $node->span->start))) === ''
            ) {
                return $comment;
            }
        }

        return null;
    }

    /** The whole lines something is on, unless there is anything else on them. */
    public static function getLines(Span $span, SourceFile $source): Span
    {
        $before = substr($source->contents, offset: 0, length: $span->start);
        $line = strrpos($before, needle: "\n");
        $start = $line === false ? 0 : $line + 1;
        $matches = [];
        preg_match('/\G[ \t]*(?:\R|\z)/', $source->contents, $matches, offset: $span->end);
        $isAlone = $matches !== [] && trim(substr($before, $start)) === '';

        return $isAlone ? new Span($start, $span->end + strlen($matches[0] ?? '')) : $span;
    }

    /** Those lines and the blank one that is then one too many. */
    public static function getBlock(Span $span, SourceFile $source): Span
    {
        $lines = self::getLines($span, $source);
        $matches = [];
        if (preg_match('/\G[ \t]*\R/', $source->contents, $matches, offset: $lines->end) === 1) {
            return new Span($lines->start, $lines->end + strlen($matches[0] ?? ''));
        }

        $before = substr($source->contents, offset: 0, length: $lines->start);

        return preg_match('/\n([ \t]*\R)\z/', $before, $matches) === 1
            ? new Span($lines->start - strlen($matches[1] ?? ''), $lines->end)
            : $lines;
    }
}
