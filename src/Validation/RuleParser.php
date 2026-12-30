<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\ArrayRule;
use Illuminate\Validation\Rules\Dimensions;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\ImageFile;
use Illuminate\Validation\Rules\In;
use PhpParser\ConstExprEvaluationException;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\FunctionLike;

use function array_key_exists;
use function enum_exists;
use function explode;
use function is_a;
use function is_array;
use function is_string;
use function preg_match;
use function str_contains;
use function str_starts_with;
use function strtolower;

/**
 * Reads the rules of one field.
 */
final class RuleParser
{
    /** The rules that say something about the value, by the class of the object that stands for them. */
    private const RULES = [
        ArrayRule::class => 'array',
        Dimensions::class => 'dimensions',
        'Illuminate\Validation\Rules\ExcludeIf' => 'exclude_if',
        'Illuminate\Validation\Rules\ExcludeUnless' => 'exclude_unless',
        'Illuminate\Validation\Rules\ExcludeWith' => 'exclude_with',
        'Illuminate\Validation\Rules\ExcludeWithout' => 'exclude_without',
        File::class => 'file',
        ImageFile::class => 'image',
        'Illuminate\Validation\Rules\Numeric' => 'numeric',
        'Illuminate\Validation\Rules\StringRule' => 'string',
    ];

    public function __construct(
        private readonly ExpressionReader $expressions,
        private readonly RuleBuilders $builders,
    ) {}

    /**
     * @param list<Expr> $rules
     * @param class-string $class The class the rules are in.
     */
    public function parse(array $rules, string $class): RuleTokens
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
                $this->parseString($token, $tokens);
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

    private function parseString(string $rule, RuleTokens $tokens): void
    {
        $parts = explode(':', $rule, limit: 2);
        $name = strtolower($parts[0]);
        $argument = $parts[1] ?? '';
        $tokens->names[] = $name;

        switch ($name) {
            case 'array':
            case 'list':
                $tokens->strippable = $tokens->strippable || !array_key_exists(1, $parts);
                break;
            case 'enum':
                $tokens->enum = enum_exists($argument) ? $argument : $tokens->enum;
                break;
            case 'min':
                $tokens->min = $this->parseInt($argument);
                break;
            case 'max':
                $tokens->max = $this->parseInt($argument);
                break;
            case 'between':
                $bounds = explode(',', $argument, limit: 2);
                $tokens->min = $this->parseInt($bounds[0]);
                $tokens->max = $this->parseInt($bounds[1] ?? '');
                break;
            case 'bool':
            case 'boolean':
                $tokens->strict = $tokens->strict || $argument === 'strict';
                break;
            case 'in':
                $tokens->hasUnknownIn = $tokens->hasUnknownIn || str_contains($argument, ExpressionReader::UNKNOWN);
                $tokens->in = [...$tokens->in, ...explode(',', $argument)];
                break;
            default:
        }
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
        $name = self::RULES[$type ?? ''] ?? null;
        if ($name !== null) {
            $tokens->names[] = $name;
        }

        $tokens->strippable = $tokens->strippable || $this->isBareArray($root, $class, $type);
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
     * Laravel strips a parent whose rules hold exactly `array`, and casts every
     * rule object to a string first. A rule that is not known may be one.
     *
     * @param class-string $class
     * @param class-string|null $type
     */
    private function isBareArray(Expr $rule, string $class, ?string $type): bool
    {
        if ($type === ArrayRule::class) {
            $arguments = $this->builders->getArguments($rule, $class, ArrayRule::class, 'array') ?? [];

            try {
                return $arguments === [] || $this->expressions->read($arguments[0], $class) === [];
            } catch (ConstExprEvaluationException) {
                return true;
            }
        }

        if ($type === null) {
            return true;
        }

        $wrapped = [
            Closure::class,
            ValidationRule::class,
            'Illuminate\Contracts\Validation\Rule',
            'Illuminate\Contracts\Validation\InvokableRule',
        ];
        foreach ($wrapped as $contract) {
            if (is_a($type, $contract, allow_string: true)) {
                return false;
            }
        }

        return !str_starts_with($type, 'Illuminate\Validation\Rules\\');
    }

    private function parseInt(string $value): ?int
    {
        return preg_match('/^[+-]?\d+$/', $value) === 1 ? (int) $value : null;
    }
}
