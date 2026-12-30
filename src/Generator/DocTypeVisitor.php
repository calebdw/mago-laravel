<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Generator;

use Closure;
use PHPStan\PhpDocParser\Ast\AbstractNodeVisitor;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\Node;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeItemNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ObjectShapeItemNode;
use PHPStan\PhpDocParser\Ast\Type\ThisTypeNode;

use function str_contains;

/**
 * Replaces every name in a doc block.
 */
final class DocTypeVisitor extends AbstractNodeVisitor
{
    /** @param Closure(string): string $resolve */
    public function __construct(
        private readonly Closure $resolve,
    ) {}

    public function enterNode(Node $node): ?Node
    {
        // The key of a shape looks like a type, but is not one.
        if (
            ($node instanceof ArrayShapeItemNode || $node instanceof ObjectShapeItemNode)
            && $node->keyName instanceof IdentifierTypeNode
        ) {
            $node->keyName = new ConstExprStringNode($node->keyName->name, ConstExprStringNode::SINGLE_QUOTED);
        }

        if ($node instanceof ConstFetchNode && $node->className !== '') {
            $node->className = ($this->resolve)($node->className);
        }

        return null;
    }

    public function leaveNode(Node $node): ?Node
    {
        return match (true) {
            $node instanceof ThisTypeNode => new IdentifierTypeNode(($this->resolve)('$this')),
            // `static<...>` has become a builder with arguments of its own.
            $node instanceof GenericTypeNode && str_contains((string) $node->type, '<') => $node->type,
            $node instanceof IdentifierTypeNode => new IdentifierTypeNode(($this->resolve)($node->name)),
            default => null,
        };
    }
}
