<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use ReflectionClass;

use function array_key_exists;
use function array_values;
use function class_parents;
use function file_get_contents;
use function is_a;
use function preg_match;
use function strcasecmp;
use function substr;

/**
 * Reads the class in `@extends Parent<Class>`, which Mago's metadata leaves out.
 */
final class ExtendsHelper
{
    /** @var array<string, string|null> */
    private array $extends = [];

    /**
     * @param class-string $ancestor
     *
     * @return string|null The first type argument given to the ancestor.
     */
    public function getArgument(string $class, string $ancestor): ?string
    {
        if (!is_a($class, $ancestor, allow_string: true)) {
            return null;
        }

        foreach ([$class, ...$this->getParents($class)] as $candidate) {
            $argument = $this->getOwnArgument($candidate);
            if ($argument !== null) {
                return $argument;
            }
        }

        return null;
    }

    /**
     * @param class-string $class
     *
     * @return list<class-string>
     */
    private function getParents(string $class): array
    {
        $parents = class_parents($class);

        return $parents === false ? [] : array_values($parents);
    }

    /** @param class-string $class */
    private function getOwnArgument(string $class): ?string
    {
        if (!array_key_exists($class, $this->extends)) {
            $this->extends[$class] = $this->read(new ReflectionClass($class));
        }

        return $this->extends[$class];
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private function read(ReflectionClass $class): ?string
    {
        $matches = [];
        $found = preg_match(
            '/@(?:phpstan-|template-)?extends\s+[\w\\\\]+\s*<\s*([\w\\\\]+)\s*[<,>]/',
            (string) $class->getDocComment(),
            $matches,
        );
        if ($found !== 1) {
            return null;
        }

        $code = file_get_contents((string) $class->getFileName());
        if ($code === false) {
            return null;
        }

        $names = new NameResolver(new Collecting());
        $visitor = new class($names, $class->getShortName(), $matches[1]) extends NodeVisitorAbstract {
            public ?string $resolved = null;

            public function __construct(
                private readonly NameResolver $names,
                private readonly string $class,
                private readonly string $type,
            ) {}

            public function enterNode(Node $node): null
            {
                if ($node instanceof ClassLike && strcasecmp($node->name?->toString() ?? '', $this->class) === 0) {
                    $this->resolved = $this->resolve($this->type);
                }

                return null;
            }

            private function resolve(string $type): string
            {
                return $type[0] === '\\'
                    ? substr($type, offset: 1)
                    : $this->names->getNameContext()->getResolvedClassName(new Name($type))->toString();
            }
        };

        $traverser = new NodeTraverser($names, $visitor);
        $traverser->traverse((new ParserFactory())
            ->createForNewestSupportedVersion()
            ->parse($code, new Collecting()) ?? []);

        return $visitor->resolved;
    }
}
