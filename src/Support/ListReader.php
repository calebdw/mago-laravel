<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Span;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce as AssignCoalesce;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;

use function array_key_exists;
use function array_slice;
use function count;
use function is_string;

/**
 * Reads from the source whether what a collection gives is a list.
 */
final class ListReader
{
    /** Functions that give a list, or true if that takes a list. */
    private const array FUNCTIONS = ['array_keys' => false, 'array_reverse' => true, 'array_values' => false];

    private string $key = 'int';

    /** @var array<string, true> The variables that are being looked at, as one may be set from itself. */
    private array $seen = [];

    public function __construct(
        private readonly SourceReader $sources,
    ) {}

    /**
     * @param list<string> $path the keys that lead to the list
     * @param string $key the type of the keys it has
     */
    public function isList(string $contents, Span $span, array $path, string $key): bool
    {
        $this->key = $key;
        $this->seen = [];

        $found = $this->sources->find($contents, $span);

        return $found !== null && $this->isListIn($found[0], $path, $found[1]);
    }

    /** @param list<string> $path */
    private function isListIn(Expr $expression, array $path, ?Node $function): bool
    {
        $branches = match (true) {
            $expression instanceof Ternary => [$expression->if ?? $expression->cond, $expression->else],
            $expression instanceof Coalesce => [$expression->left, $expression->right],
            $expression instanceof Assign, $expression instanceof AssignCoalesce => [$expression->expr],
            default => [],
        };
        foreach ($branches as $branch) {
            if (!$this->isListIn($branch, $path, $function)) {
                return false;
            }
        }

        return (
            $branches !== []
            || match (true) {
                $expression instanceof Variable => $this->isListVariable($expression, $path, $function),
                $expression instanceof Array_ => $this->isListInArray($expression, $path, $function),
                $expression instanceof ConstFetch => $expression->name->toLowerString() === 'null',
                default => $path === [] && $this->isListFrom($expression, $function),
            }
        );
    }

    private function isListFrom(Expr $expression, ?Node $function): bool
    {
        return $this->isListFunction($expression, $function) || $this->isListCall($expression, $function);
    }

    /** @param list<string> $path */
    private function isListInArray(Array_ $array, array $path, ?Node $function): bool
    {
        if ($path === []) {
            foreach ($array->items as $item) {
                if ($item->key !== null || $item->unpack) {
                    return false;
                }
            }

            return true;
        }

        $value = null;
        foreach ($array->items as $item) {
            if ($item->unpack) {
                return false;
            }

            if ($item->key instanceof String_ && $item->key->value === $path[0]) {
                $value = $item->value;
            }
        }

        return $value !== null && $this->isListIn($value, array_slice($path, offset: 1), $function);
    }

    /**
     * Whether everything the variable is set to in the function is a list.
     *
     * @param list<string> $path
     */
    private function isListVariable(Variable $variable, array $path, ?Node $function): bool
    {
        $name = $variable->name;
        if ($function === null || !is_string($name)) {
            return false;
        }

        if (array_key_exists($name, $this->seen)) {
            return true;
        }

        $this->seen[$name] = true;

        $values = VariableHelper::getValues($function, $name);
        foreach ($values as $value) {
            if ($value instanceof Variable || !$this->isListIn($value, $path, $function)) {
                return false;
            }
        }

        return $values !== [];
    }

    private function isListFunction(Expr $expression, ?Node $function): bool
    {
        $takesList = self::FUNCTIONS[CallHelper::getFunction($expression) ?? ''] ?? null;

        return (
            CallHelper::getMethod($expression) === 'cases'
            || $takesList === false
            || $takesList === true
            && $this->hasListArgument($expression, $function)
        );
    }

    /** Whether `collect()` was given a list, whose keys are then known not to be negative. */
    private function isCollectedList(Expr $expression, ?Node $function): bool
    {
        return (
            CallHelper::getFunction($expression) === 'collect'
            && ($this->key === 'non-negative-int' || $this->hasListArgument($expression, $function))
        );
    }

    /** Whether the only argument is a list, as another one may keep the keys. */
    private function hasListArgument(Expr $expression, ?Node $function): bool
    {
        $arguments = $expression instanceof CallLike ? $expression->getArgs() : [];

        return count($arguments) === 1 && $this->isListIn($arguments[0]->value, [], $function);
    }

    private function isListCall(Expr $expression, ?Node $function): bool
    {
        if (!in_array(CallHelper::getMethod($expression), ['all', 'toarray'], strict: true)) {
            return false;
        }

        while ($expression instanceof MethodCall || $expression instanceof NullsafeMethodCall) {
            $expression = $expression->var;
            if ($this->isCollectedList($expression, $function)) {
                return true;
            }

            $isList = CallHelper::isList($expression);
            if ($isList !== null) {
                return $isList;
            }
        }

        return false;
    }
}
