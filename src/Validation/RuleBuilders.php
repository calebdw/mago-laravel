<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use Illuminate\Validation\Rule;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use ReflectionClass;
use ReflectionNamedType;

use function class_exists;
use function in_array;
use function is_string;
use function ltrim;
use function method_exists;
use function preg_match;

/**
 * Reads the calls that make a rule, like `Rule::enum(Status::class)`.
 */
final class RuleBuilders
{
    public function __construct(
        private readonly ExpressionReader $expressions,
    ) {}

    /**
     * The rule behind a builder that only makes a string, like `Rule::required()`.
     *
     * @param class-string $class
     */
    public function getString(Expr $rule, string $class): ?string
    {
        if (
            !$rule instanceof StaticCall
            || $rule->args !== []
            || !$rule->class instanceof Name
            || !$rule->name instanceof Identifier
            || $this->expressions->getClass($rule->class, $class) !== Rule::class
            || !method_exists(Rule::class, $rule->name->toString())
        ) {
            return null;
        }

        $method = (new ReflectionClass(Rule::class))->getMethod($rule->name->toString());
        if ($method->getNumberOfRequiredParameters() > 0) {
            return null;
        }

        $value = $method->invoke(null);

        return is_string($value) ? $value : null;
    }

    /**
     * The arguments of `Rule::$method()` or `new $object()`, or null for anything else.
     *
     * @param class-string $class
     * @param class-string $object
     *
     * @return list<Expr>|null
     */
    public function getArguments(Expr $rule, string $class, string $object, string $method): ?array
    {
        if (!$rule instanceof StaticCall && !$rule instanceof New_ || !$rule->class instanceof Name) {
            return null;
        }

        $called = $this->expressions->getClass($rule->class, $class);
        $matches = $rule instanceof New_
            ? $called === $object
            : $called === Rule::class && $rule->name instanceof Identifier && $rule->name->toString() === $method;
        if (!$matches) {
            return null;
        }

        $arguments = [];
        foreach ($rule->args as $argument) {
            if (!$argument instanceof Arg) {
                return null;
            }

            $arguments[] = $argument->value;
        }

        return $arguments;
    }

    /**
     * The class of the rule an expression makes.
     *
     * @param class-string $class
     *
     * @return class-string|null
     */
    public function getClass(Expr $rule, string $class): ?string
    {
        if (!$rule instanceof StaticCall && !$rule instanceof New_ || !$rule->class instanceof Name) {
            return null;
        }

        $called = $this->expressions->getClass($rule->class, $class);
        if ($called === null || $rule instanceof New_) {
            return $called;
        }

        return $rule->name instanceof Identifier ? $this->getReturnedClass($called, $rule->name->toString()) : null;
    }

    /**
     * Laravel's rule builders only say what they return in their doc comments.
     *
     * @param class-string $class
     *
     * @return class-string|null
     */
    private function getReturnedClass(string $class, string $method): ?string
    {
        if (!method_exists($class, $method)) {
            return null;
        }

        $reflection = (new ReflectionClass($class))->getMethod($method);
        $match = [];
        $type = $reflection->getReturnType();
        $isWritten = preg_match(
            '/@return\s+(?:\(\$\w+ is null \? )?([\\\\\w$]+)/',
            (string) $reflection->getDocComment(),
            $match,
        );
        $name = $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : '';
        $name = ltrim($name === '' && $isWritten === 1 ? $match[1] : $name, characters: '\\');
        if (in_array($name, ['static', 'self', '$this'], strict: true)) {
            return $class;
        }

        foreach ([$name, $reflection->getDeclaringClass()->getNamespaceName() . '\\' . $name] as $candidate) {
            if (class_exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
