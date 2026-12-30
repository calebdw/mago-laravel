<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\Application;
use Illuminate\Contracts\Validation\Factory;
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
use Throwable;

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
    private ?bool $stripsArrays = null;

    public function __construct(
        private readonly Parser $parser,
        private readonly Application $application,
        private readonly ExpressionReader $expressions,
        private readonly RuleBranches $branches,
        private readonly RuleParser $rules,
        private readonly ValueTypes $values,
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

            $fields[$path] = $this->readField($item->value, $class);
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

    /** @param class-string $class */
    private function readField(Expr $rules, string $class): Field
    {
        $isRequired = true;
        $isNullable = false;
        $isStrippable = false;
        $isExcludable = false;
        $types = [];
        foreach ($this->branches->split($rules, $class) as $branch) {
            $tokens = $this->rules->parse($branch, $class);
            $isRequired = $isRequired && $tokens->isRequired();
            $isNullable = $isNullable || $tokens->has('nullable');
            $isStrippable = $isStrippable || $tokens->strippable;
            $isExcludable = $isExcludable || $tokens->isExcludable();
            if (!$tokens->has('exclude', 'missing')) {
                $types[] = $this->values->getType($tokens);
            }
        }

        return new Field(
            type: TypeParser::union(...$types),
            required: $isRequired,
            nullable: $isNullable,
            strippable: $isStrippable && $this->stripsArrays(),
            excludable: $isExcludable,
        );
    }

    /** Whether `validated()` leaves out the keys of an array that have no rules. An app can turn that off. */
    private function stripsArrays(): bool
    {
        if ($this->stripsArrays === null) {
            try {
                $validator = $this->application->boot()->make(Factory::class)->make([], []);
                $this->stripsArrays = (bool) ($validator->excludeUnvalidatedArrayKeys ?? true);
            } catch (Throwable) {
                $this->stripsArrays = true;
            }
        }

        return $this->stripsArrays;
    }
}
