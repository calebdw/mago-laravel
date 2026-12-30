<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use Illuminate\Validation\Rules\ArrayRule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;
use PhpParser\ConstExprEvaluationException;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\FunctionLike;

use function array_map;
use function enum_exists;
use function explode;
use function is_array;
use function is_string;
use function preg_match;

/**
 * Reads the rules of one field.
 */
final class RuleParser
{
    public function __construct(
        private readonly ExpressionReader $expressions,
        private readonly RuleBuilders $builders,
        private readonly RuleBranches $branches,
    ) {}

    /**
     * @param class-string $class The class the rules are in.
     *
     * @return list<RuleTokens> One for each list of rules the field can have.
     */
    public function parseAll(Expr $rules, string $class): array
    {
        return array_map(
            fn(array $branch): RuleTokens => $this->parse($branch, $class),
            $this->branches->split($rules, $class),
        );
    }

    /**
     * @param list<Expr> $rules
     * @param class-string $class
     */
    private function parse(array $rules, string $class): RuleTokens
    {
        $tokens = new RuleTokens();
        foreach ($rules as $rule) {
            if ($rule instanceof FunctionLike) {
                continue;
            }

            try {
                $value = $this->expressions->read($rule, $class);
            } catch (ConstExprEvaluationException) {
                $value = $this->builders->getString($rule, $class) ?? $this->readParts($rule, $class);
                if ($value === null) {
                    $this->parseObject($rule, $class, $tokens);
                }
            }

            foreach (is_string($value) ? explode('|', $value) : [] as $token) {
                $tokens->add($token);
            }
        }

        return $tokens;
    }

    /**
     * A rule like `'required|exists:' . $table`, with a mark for what is not known.
     *
     * @param class-string $class
     */
    private function readParts(Expr $rule, string $class): ?string
    {
        $value = $this->expressions->readText($rule, $class);

        // What is not known can be a whole list of rules when it is not the argument of one.
        return $value === null || preg_match('/(^|\|)[^:|]*' . ExpressionReader::UNKNOWN . '/', $value) === 1
            ? null
            : $value;
    }

    /** @param class-string $class */
    private function parseObject(Expr $rule, string $class, RuleTokens $tokens): void
    {
        $root = $rule;
        while ($root instanceof MethodCall || $root instanceof NullsafeMethodCall) {
            $root = $root->var;
        }

        $enum = $this->builders->getArguments($root, $class, Enum::class, 'enum');
        if ($enum !== null) {
            $this->parseEnum($enum, $class, $tokens);

            return;
        }

        foreach ($this->builders->getArguments($root, $class, In::class, 'in') ?? [] as $argument) {
            $this->parseIn($argument, $class, $tokens);
        }

        $type = $this->builders->getClass($root, $class);
        $tokens->addObject($type, $type !== ArrayRule::class || $this->isBareArray($root, $class));
    }

    /**
     * @param list<Expr> $arguments
     * @param class-string $class
     */
    private function parseEnum(array $arguments, string $class, RuleTokens $tokens): void
    {
        $tokens->names[] = 'enum';

        try {
            $enum = $arguments === [] ? null : $this->expressions->read($arguments[0], $class);
        } catch (ConstExprEvaluationException) {
            return;
        }

        $tokens->enum = is_string($enum) && enum_exists($enum) ? $enum : $tokens->enum;
    }

    /** @param class-string $class */
    private function parseIn(Expr $argument, string $class, RuleTokens $tokens): void
    {
        $tokens->names[] = 'in';

        try {
            $values = $this->expressions->read($argument, $class);
        } catch (ConstExprEvaluationException) {
            $tokens->hasUnknownIn = true;

            return;
        }

        foreach (is_array($values) ? $values : [$values] as $value) {
            $tokens->in[] = $value instanceof \BackedEnum ? $value->value : $value;
        }
    }

    /**
     * `Rule::array()` stands for `array`, and `Rule::array(['a'])` for `array:a`.
     *
     * @param class-string $class
     */
    private function isBareArray(Expr $rule, string $class): bool
    {
        $arguments = $this->builders->getArguments($rule, $class, ArrayRule::class, 'array') ?? [];

        try {
            return $arguments === [] || $this->expressions->read($arguments[0], $class) === [];
        } catch (ConstExprEvaluationException) {
            return true;
        }
    }
}
