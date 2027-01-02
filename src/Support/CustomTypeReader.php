<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;

use function file_get_contents;
use function preg_match;

/**
 * Finds the methods of the project that have one of our types in their PHPDoc.
 */
final class CustomTypeReader
{
    private const string TAG = '/@(?:phpstan-|psalm-)?(?:param|return)\b.*?\b(?:' . CustomTypeHelper::PATTERN . ')\b/s';

    public function __construct(
        private readonly Parser $parser,
    ) {}

    /** @return list<array{class-string, non-empty-string}> */
    public function getMethods(): array
    {
        $methods = [];
        foreach (OwnFiles::find('/\b(?:' . CustomTypeHelper::PATTERN . ')\b/') as $file) {
            $statements = (new NodeTraverser(new NameResolver()))->traverse(
                $this->parser->parse((string) file_get_contents($file), new Collecting()) ?? [],
            );
            foreach ((new NodeFinder())->findInstanceOf($statements, ClassLike::class) as $class) {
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

    private function hasType(ClassMethod $method): bool
    {
        return preg_match(self::TAG, $method->getDocComment()?->getText() ?? '') === 1;
    }
}
