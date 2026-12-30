<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use PhpParser\ConstExprEvaluationException;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use ReflectionClass;

use function count;
use function file_get_contents;
use function is_int;
use function is_string;
use function method_exists;

/**
 * Reads the rules a form request returns from `rules()`.
 *
 * Calling `rules()` would be easier, but it needs a real request.
 */
final class RulesReader
{
    public function __construct(
        private readonly Parser $parser,
        private readonly ExpressionReader $expressions,
        private readonly RuleParser $rules,
        private readonly FieldFactory $fields,
    ) {}

    /**
     * One request runs one `return`, so each has its own rules.
     *
     * @param class-string $class
     *
     * @return list<Rules> Empty when one of them is not a plain array.
     */
    public function read(string $class): array
    {
        if (!method_exists($class, 'rules')) {
            return [];
        }

        $class = (new ReflectionClass($class))
            ->getMethod('rules')
            ->getDeclaringClass();
        $statements = $this->parse((string) $class->getFileName(), $class->getName());

        $returns = [];
        foreach (ReturnFinder::find($statements) as $return) {
            if (!$return->expr instanceof Array_) {
                return [];
            }

            $returns[] = $this->readArray($return->expr, $class->getName());
        }

        return $returns;
    }

    /** @return array<Node> The statements of its `rules()` method. */
    private function parse(string $file, string $class): array
    {
        $code = $file === '' ? false : file_get_contents($file);
        if ($code === false) {
            return [];
        }

        try {
            $statements = (new NodeTraverser(new NameResolver()))->traverse($this->parser->parse($code) ?? []);
        } catch (Error) {
            return [];
        }

        foreach ((new NodeFinder())->findInstanceOf($statements, Class_::class) as $node) {
            if ($node->namespacedName?->toString() === $class) {
                return $node->getMethod('rules')->stmts ?? [];
            }
        }

        return [];
    }

    /** @param class-string $class */
    private function readArray(Array_ $array, string $class): Rules
    {
        $fields = [];
        $open = false;
        foreach ($array->items as $item) {
            if ($item->unpack) {
                $spread = $item->value instanceof Array_
                    ? $this->readArray($item->value, $class)
                    : $this->readParent($item->value, $class);
                $open = $open || ($spread->open ?? true);
                foreach ($spread->fields ?? [] as $path => $field) {
                    if (is_string($path)) {
                        $fields[$path] = $field;

                        continue;
                    }

                    // PHP numbers the integer keys of a spread again.
                    $fields[] = $field;
                }

                continue;
            }

            $path = $item->key === null ? null : $this->readPath($item->key, $class);
            if ($path === null) {
                $open = true;

                continue;
            }

            $fields[$path] = $this->fields->create(...$this->rules->parseAll($item->value, $class));
        }

        return new Rules($fields, $open);
    }

    /** @param class-string $class */
    private function readPath(Expr $key, string $class): int|string|null
    {
        try {
            $path = $this->expressions->read($key, $class);
        } catch (ConstExprEvaluationException) {
            return null;
        }

        return is_int($path) || is_string($path) ? $path : null;
    }

    /**
     * The rules behind `...parent::rules()`.
     *
     * @param class-string $class
     */
    private function readParent(Expr $spread, string $class): ?Rules
    {
        $parent = (new ReflectionClass($class))->getParentClass();
        if (
            $parent === false
            || !$spread instanceof StaticCall
            || !$spread->class instanceof Name
            || !$spread->name instanceof Identifier
            || $spread->class->toLowerString() !== 'parent'
            || $spread->name->toLowerString() !== 'rules'
        ) {
            return null;
        }

        $returns = $this->read($parent->getName());

        return count($returns) === 1 ? $returns[0] : null;
    }
}
