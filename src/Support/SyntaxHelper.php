<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function array_map;
use function array_merge;
use function array_values;
use function count;
use function in_array;
use function ltrim;
use function preg_match;
use function strtolower;
use function substr;

/**
 * Reads what is written in the code, without knowing any types.
 */
final class SyntaxHelper
{
    private const array WRAPPERS = [NodeKind::Expression, NodeKind::Call, NodeKind::Access];

    private const array PARTS = [
        NodeKind::ArrayElement,
        NodeKind::ValueArrayElement,
        NodeKind::KeyValueArrayElement,
        NodeKind::BinaryOperator,
        NodeKind::UnaryPrefixOperator,
    ];

    /**
     * Finds nodes in a file, without going through it when the text does not match in the first place.
     *
     * @return list<Node>
     */
    public static function search(SourceFile $source, string $pattern, NodeKind ...$kinds): array
    {
        return (
            preg_match($pattern, $source->contents) === 1
                ? array_merge(...array_map($source->getNodes(...), array_values($kinds)))
                : []
        );
    }

    /** Mago wraps a call in an `Expression` and a `Call`, neither of which says anything. */
    public static function unwrap(Node $node, SourceFile $source): Node
    {
        while (in_array($node->kind, self::WRAPPERS, strict: true)) {
            $child = $source->getChildren($node)[0] ?? null;
            if ($child === null) {
                break;
            }

            $node = $child;
        }

        return $node;
    }

    /** The value of a string that has nothing in it to escape. */
    public static function getString(Node $node, SourceFile $source): ?string
    {
        $node = self::unwrap($node, $source);
        $matches = [];

        return $node->kind === NodeKind::Literal
        && preg_match('/^([\'"])([^\'"\\\\$]*)\1$/D', $source->getText($node), $matches) === 1
            ? $matches[2] ?? ''
            : null;
    }

    /** Whether it can be evaluated at any time, like `404`, `'Not found'` or `Response::HTTP_NOT_FOUND`. */
    public static function isConstant(Node $node, SourceFile $source): bool
    {
        $node = self::unwrap($node, $source);
        $children = $source->getChildren($node);
        if (in_array(
            $node->kind,
            [NodeKind::Array, NodeKind::UnaryPrefix, NodeKind::Binary, ...self::PARTS],
            strict: true,
        )) {
            foreach ($children as $child) {
                if (!in_array($child->kind, [NodeKind::Keyword], strict: true) && !self::isConstant($child, $source)) {
                    return false;
                }
            }

            return preg_match('/^(?:\+\+|--|&|@)/', $source->getText($node)) !== 1;
        }

        return (
            in_array($node->kind, [NodeKind::Literal, NodeKind::MagicConstant, NodeKind::ConstantAccess], strict: true)
            || $node->kind === NodeKind::ClassConstantAccess
            && preg_match('/^[\w\\\\]+::\w+$/D', $source->getText($node)) === 1
        );
    }

    /** The parentheses of a call, with all that is in them. */
    public static function getArgumentList(CallExpression $call, SourceFile $source): ?Node
    {
        $children = $source->getChildren($call->node);
        $list = $children[count($children) - 1] ?? null;

        return $list?->kind === NodeKind::ArgumentList ? $list : null;
    }

    /** Whether the arguments are in order, without names or `...`, and as many as that. */
    public static function hasPlainArguments(CallExpression $call, int $minimum, int $maximum): bool
    {
        foreach ($call->arguments as $argument) {
            if ($argument->name !== null || $argument->unpacked) {
                return false;
            }
        }

        return count($call->arguments) >= $minimum && count($call->arguments) <= $maximum;
    }

    /** Whether the call is made on a facade, under its full name or its alias. */
    public static function isFacadeCall(CallExpression $call, string $facade, SourceFile $source): bool
    {
        $name = $call->isStaticMethod() && $call->receiver !== null
            ? $source->getResolvedName($call->receiver)?->name
            : null;

        return (
            $name !== null
            && in_array(
                strtolower(ltrim($name, characters: '\\')),
                [strtolower($facade), strtolower('Illuminate\\Support\\Facades\\' . $facade)],
                strict: true,
            )
        );
    }

    /** Whether there is a `!` right in front of it. */
    public static function isNegated(Node $node, SourceFile $source): bool
    {
        $start = $node->span->start;
        $before = $start > 50
            ? substr($source->contents, $start - 50, length: 50)
            : substr($source->contents, offset: 0, length: $start);

        return preg_match('/!\s*$/D', $before) === 1;
    }
}
