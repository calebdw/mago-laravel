<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;

use function file_get_contents;
use function preg_match;

/**
 * Finds the methods and functions of the project that have one of our types in their PHPDoc.
 */
final class CustomTypeReader
{
    private const string CONTENTS = '/\b(?:' . CustomTypeHelper::PATTERN . ')\b/';
    private const string TAG = '/@(?:phpstan-|psalm-)?(?:param|return)\b.*?\b(?:' . CustomTypeHelper::PATTERN . ')\b/s';

    public function __construct(
        private readonly Parser $parser,
    ) {}

    /** @return list<array{class-string, non-empty-string}> */
    public function getMethods(): array
    {
        $methods = [];
        foreach (OwnFiles::find(self::CONTENTS) as $file) {
            foreach ($this->getNodes($file, ClassLike::class) as $class) {
                /** @var class-string|null $name */
                $name = $class->namespacedName?->toString();
                foreach ($class->getMethods() as $method) {
                    if ($name === null || !$this->hasType($method)) {
                        continue;
                    }

                    $methods[] = [$name, $method->name->toString()];
                }
            }
        }

        return $methods;
    }

    /** @return list<non-empty-string> */
    public function getFunctions(): array
    {
        $functions = [];
        foreach ([...OwnFiles::find(self::CONTENTS), ...OwnFiles::findLoaded(self::CONTENTS)] as $file) {
            foreach ($this->getNodes($file, Function_::class) as $function) {
                if (!$this->hasType($function)) {
                    continue;
                }

                $functions[] = ($function->namespacedName ?? $function->name)->toString();
            }
        }

        return $functions;
    }

    /**
     * @template TNode of Node
     *
     * @param class-string<TNode> $class
     *
     * @return array<TNode>
     */
    private function getNodes(string $file, string $class): array
    {
        $statements = $this->parser->parse((string) file_get_contents($file), new Collecting()) ?? [];

        return (new NodeFinder())->findInstanceOf(
            (new NodeTraverser(new NameResolver()))->traverse($statements),
            $class,
        );
    }

    private function hasType(FunctionLike $function): bool
    {
        return preg_match(self::TAG, $function->getDocComment()?->getText() ?? '') === 1;
    }
}
