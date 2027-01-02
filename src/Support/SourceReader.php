<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Span;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PhpParser\NodeFinder;
use PhpParser\Parser;

use function count;

/**
 * Finds the code a report is about.
 */
final class SourceReader
{
    private string $contents = '';

    /** @var array<Node> */
    private array $nodes = [];

    public function __construct(
        private readonly Parser $parser,
    ) {}

    /** @return array{Expr, ?Node}|null The expression and the function it is in. */
    public function find(string $contents, Span $span): ?array
    {
        if ($contents !== $this->contents) {
            $this->contents = $contents;
            $this->nodes = $this->parser->parse($contents, new Collecting()) ?? [];
        }

        $finder = new NodeFinder();
        $expression = $finder->findFirst(
            $this->nodes,
            static fn(Node $node): bool => (
                $node instanceof Expr
                && $node->getStartFilePos() >= $span->start
                && $node->getEndFilePos() < $span->end
            ),
        );

        if (!$expression instanceof Expr) {
            return null;
        }

        $functions = $finder->find(
            $this->nodes,
            static fn(Node $node): bool => (
                $node instanceof FunctionLike
                && $node->getStartFilePos() <= $span->start
                && $node->getEndFilePos() >= $expression->getEndFilePos()
            ),
        );

        return [$expression, $functions[count($functions) - 1] ?? null];
    }
}
