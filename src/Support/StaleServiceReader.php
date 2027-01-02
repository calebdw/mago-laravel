<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Config\Repository as RepositoryContract;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;

use function array_diff;
use function array_slice;
use function count;
use function in_array;
use function is_a;
use function ltrim;
use function preg_match;
use function strtolower;

/**
 * Finds `new Report($app)` and `new Report($app['request'])` in the closure of a binding.
 */
final class StaleServiceReader
{
    private const SERVICES = [
        'request',
        'config',
        Request::class,
        Repository::class,
        RepositoryContract::class,
    ];

    /**
     * @param string|null $container The variable that holds the container, if that one counts too.
     *
     * @return list<Node> The arguments that are only right for the first request.
     */
    public static function read(Node $closure, ?string $container, NodeAnalysisContext $context): array
    {
        $source = $context->source;
        $found = [];
        foreach ($source->getDescendants($closure, NodeKind::Instantiation) as $new) {
            if (!self::isKept($new, $closure, $context)) {
                continue;
            }

            foreach (self::getArguments($new, $context) as $argument) {
                if (!self::isStale($argument, $container, $context)) {
                    continue;
                }

                $found[] = $argument;
            }
        }

        return $found;
    }

    /** Whether the object is made right away, and not only to call a method on it. */
    private static function isKept(Node $new, Node $closure, NodeAnalysisContext $context): bool
    {
        foreach ($context->source->getAncestors($new) as $ancestor) {
            if ($ancestor->id === $closure->id) {
                return true;
            }

            if (in_array(
                $ancestor->kind,
                [
                    NodeKind::ArrowFunction,
                    NodeKind::Closure,
                    NodeKind::AnonymousClass,
                    NodeKind::MethodCall,
                    NodeKind::NullSafeMethodCall,
                    NodeKind::PropertyAccess,
                    NodeKind::NullSafePropertyAccess,
                ],
                strict: true,
            )) {
                return false;
            }
        }

        return false;
    }

    /** @return list<Node> */
    private static function getArguments(Node $new, NodeAnalysisContext $context): array
    {
        $arguments = [];
        foreach ($context->source->getChildren($new) as $list) {
            foreach ($list->kind === NodeKind::ArgumentList ? $context->source->getChildren($list) : [] as $argument) {
                while (in_array(
                    $argument->kind,
                    [
                        NodeKind::Argument,
                        NodeKind::PositionalArgument,
                        NodeKind::NamedArgument,
                        NodeKind::Parenthesized,
                        NodeKind::Expression,
                    ],
                    strict: true,
                )) {
                    $value = array_slice($context->source->getChildren($argument), offset: -1)[0] ?? null;
                    if ($value === null) {
                        break;
                    }

                    $argument = $value;
                }

                $arguments[] = $argument;
            }
        }

        return $arguments;
    }

    private static function isStale(Node $value, ?string $container, NodeAnalysisContext $context): bool
    {
        if (self::isContainer($value, $container, $context)) {
            return true;
        }

        [$receiver, $key] = self::getLookup($value, $context);

        return (
            $receiver !== null
            && $key !== null
            && self::isContainer($receiver, $container, $context)
            && self::isService($key, $context)
        );
    }

    /** @return array{?Node, ?Node} What it is looked up in, and the key. */
    private static function getLookup(Node $value, NodeAnalysisContext $context): array
    {
        if ($value->kind === NodeKind::ArrayAccess) {
            $children = $context->source->getChildren($value);

            return [$children[0] ?? null, $children[1] ?? null];
        }

        $call = CallExpression::fromExpression($context->source, $value);
        $name = strtolower((string) $call?->getName($context->source));
        if ($call?->isMethod() !== true || !in_array($name, ['get', 'make', 'makewith'], strict: true)) {
            return [null, null];
        }

        return [$call->receiver, $call->getArgument(0, 'abstract', 'id')?->value];
    }

    private static function isContainer(Node $node, ?string $container, NodeAnalysisContext $context): bool
    {
        $text = $context->source->getText($node);
        if ($text === $container) {
            return true;
        }

        $types = preg_match('/^\$this\s*->\s*app$/', $text) === 1
            ? $context->analysis->getExpressionType($node)->atomicTypes ?? []
            : [];

        return (
            count($types) === 1
            && $types[0] instanceof NamedObjectType
            && is_a($types[0]->name, Container::class, allow_string: true)
        );
    }

    private static function isService(Node $key, NodeAnalysisContext $context): bool
    {
        $names = [];
        foreach (LiteralHelper::getStrings($context->analysis->getExpressionType($key)) as $name) {
            $names[] = ltrim($name, characters: '\\');
        }

        return $names !== [] && array_diff($names, self::SERVICES) === [];
    }
}
