<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use Illuminate\Validation\Rule;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

use function in_array;

/**
 * Splits the rules of a field that depend on a condition.
 */
final class RuleBranches
{
    public function __construct(
        private readonly ExpressionReader $expressions,
    ) {}

    /**
     * Every list of rules a field can have. `['required', $isNew ? 'string' : 'integer']`
     * has two.
     *
     * @param class-string $class
     *
     * @return non-empty-list<list<Expr>>
     */
    public function split(Expr $rules, string $class): array
    {
        $choices = $this->getChoices($rules, $class);
        if ($choices !== null) {
            return [...$this->split($choices[0], $class), ...$this->split($choices[1], $class)];
        }

        if (!$rules instanceof Array_) {
            return [[$rules]];
        }

        $branches = [[]];
        foreach ($rules->items as $item) {
            $next = [];
            $isList = $item->unpack || $this->getChoices($item->value, $class) !== null;
            foreach ($isList ? $this->split($item->value, $class) : [[$item->value]] as $choice) {
                foreach ($branches as $branch) {
                    $next[] = [...$branch, ...$choice];
                }
            }

            $branches = $next;
        }

        return $branches;
    }

    /**
     * The two sides of a ternary or a `Rule::when()`.
     *
     * @param class-string $class
     *
     * @return array{Expr, Expr}|null
     */
    private function getChoices(Expr $rules, string $class): ?array
    {
        if ($rules instanceof Ternary) {
            return [$rules->if ?? $rules->cond, $rules->else];
        }

        if (
            !$rules instanceof StaticCall
            || !$rules->class instanceof Name
            || !$rules->name instanceof Identifier
            || !in_array($rules->name->toString(), ['when', 'unless'], strict: true)
            || $this->expressions->getClass($rules->class, $class) !== Rule::class
        ) {
            return null;
        }

        $then = $rules->args[1] ?? null;
        $else = $rules->args[2] ?? null;

        return $then instanceof Arg ? [$then->value, $else instanceof Arg ? $else->value : new Array_()] : null;
    }
}
