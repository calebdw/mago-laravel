<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Finds the `return` statements of a function, without those of the closures
 * and classes inside it.
 */
final class ReturnFinder extends NodeVisitorAbstract
{
    /** @var list<Return_> */
    private array $returns = [];

    /**
     * @param array<Node> $statements
     *
     * @return list<Return_>
     */
    public static function find(array $statements): array
    {
        $finder = new self();
        (new NodeTraverser($finder))->traverse($statements);

        return $finder->returns;
    }

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof FunctionLike || $node instanceof ClassLike) {
            return NodeVisitor::DONT_TRAVERSE_CHILDREN;
        }

        if ($node instanceof Return_) {
            $this->returns[] = $node;
        }

        return null;
    }
}
