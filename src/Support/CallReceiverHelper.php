<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\SourceFile;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node as ParserNode;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

use function in_array;
use function strtolower;

/**
 * Finds what a call is made on, a class name included.
 */
final class CallReceiverHelper
{
    /** @return list<NamedObjectType> */
    public function get(CallExpression $call, NodeAnalysisContext $context): array
    {
        // Mago has no type for the class name in front of a static call.
        if ($context->receiverType === null) {
            $class = $call->receiver === null ? null : $this->getClassName($call->receiver, $context->source);

            return $class === null ? [] : [$class];
        }

        $receivers = [];
        foreach ($context->receiverType->atomicTypes as $type) {
            if (!$type instanceof NamedObjectType) {
                continue;
            }

            $receivers[] = $type;
        }

        return $receivers;
    }

    private function getClassName(Node $receiver, SourceFile $source): ?NamedObjectType
    {
        if (!in_array(strtolower($source->getText($receiver)), ['self', 'static'], strict: true)) {
            $name = $source->getResolvedName($receiver)?->name;

            return $name === null ? null : $this->createType($name, isThis: false);
        }

        $statements = (new NodeTraverser(new NameResolver()))->traverse((new ParserFactory())
            ->createForNewestSupportedVersion()
            ->parse($source->contents, new Collecting()) ?? []);
        $class = (new NodeFinder())->findFirst(
            $statements,
            static fn(ParserNode $node): bool => (
                $node instanceof Class_
                && $node->namespacedName !== null
                && $node->getStartFilePos() <= $receiver->span->start
                && $node->getEndFilePos() >= $receiver->span->start
            ),
        );

        return $class instanceof Class_ && $class->namespacedName !== null
            ? $this->createType($class->namespacedName->toString(), isThis: true)
            : null;
    }

    private function createType(string $name, bool $isThis): NamedObjectType
    {
        return new NamedObjectType(
            $name,
            parameters: null,
            variances: null,
            static: false,
            isThis: $isThis,
            intersections: null,
            remappedParameters: false,
        );
    }
}
