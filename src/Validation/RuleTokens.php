<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\ArrayRule;
use Illuminate\Validation\Rules\Dimensions;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\ImageFile;

use function array_intersect;
use function array_key_exists;
use function enum_exists;
use function explode;
use function in_array;
use function is_a;
use function preg_match;
use function str_contains;
use function str_starts_with;
use function strtolower;

/**
 * The rules of one field, taken apart.
 */
final class RuleTokens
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

    /** @var list<string> */
    public array $names = [];

    /** @var class-string|null */
    public ?string $enum = null;

    public ?int $min = null;

    public ?int $max = null;

    /** @var list<mixed> The values `in` allows. */
    public array $in = [];

    /** Whether some value of `in` could not be read. */
    public bool $hasUnknownIn = false;

    public bool $strippable = false;

    public bool $strict = false;

    /** @param string $rule A rule like `max:10`. */
    public function add(string $rule): void
    {
        $parts = explode(':', $rule, limit: 2);
        $name = strtolower($parts[0]);
        $argument = $parts[1] ?? '';
        $this->names[] = $name;

        switch ($name) {
            case 'array':
            case 'list':
                $this->strippable = $this->strippable || !array_key_exists(1, $parts);
                break;
            case 'enum':
                $this->enum = enum_exists($argument) ? $argument : $this->enum;
                break;
            case 'min':
                $this->min = $this->parseInt($argument);
                break;
            case 'max':
                $this->max = $this->parseInt($argument);
                break;
            case 'between':
                $bounds = explode(',', $argument, limit: 2);
                $this->min = $this->parseInt($bounds[0]);
                $this->max = $this->parseInt($bounds[1] ?? '');
                break;
            case 'bool':
            case 'boolean':
                $this->strict = $this->strict || $argument === 'strict';
                break;
            case 'in':
                $this->hasUnknownIn = $this->hasUnknownIn || str_contains($argument, ExpressionReader::UNKNOWN);
                $this->in = [...$this->in, ...explode(',', $argument)];
                break;
            default:
        }
    }

    /**
     * Laravel strips a parent whose rules hold exactly `array`, and casts every
     * rule object to a string first. A rule that is not known may be one.
     *
     * @param string|null $class
     * @param bool $isBare Whether an `array` rule has no keys.
     */
    public function addObject(?string $class, bool $isBare = true): void
    {
        $name = self::RULES[$class ?? ''] ?? null;
        if ($name !== null) {
            $this->names[] = $name;
        }

        $this->strippable = $this->strippable || $isBare && !$this->isOtherRule((string) $class);
    }

    public function has(string ...$names): bool
    {
        return array_intersect($names, $this->names) !== [];
    }

    public function isRequired(): bool
    {
        // These fail when the field is not sent.
        return (
            $this->has('required', 'present', 'accepted', 'declined')
            && !in_array('sometimes', $this->names, strict: true)
        );
    }

    public function isExcludable(): bool
    {
        // `missing` fails when the field is sent, so it leaves the field out as well.
        return $this->has('exclude', 'exclude_if', 'exclude_unless', 'exclude_with', 'exclude_without', 'missing');
    }

    /** Whether the class makes a rule that is certainly not `array`. */
    private function isOtherRule(string $class): bool
    {
        // Laravel wraps these instead of casting them.
        $wrapped = [
            Closure::class,
            ValidationRule::class,
            'Illuminate\Contracts\Validation\Rule',
            'Illuminate\Contracts\Validation\InvokableRule',
        ];
        foreach ($wrapped as $contract) {
            if (is_a($class, $contract, allow_string: true)) {
                return true;
            }
        }

        return $class !== ArrayRule::class && str_starts_with($class, 'Illuminate\Validation\Rules\\');
    }

    private function parseInt(string $value): ?int
    {
        return preg_match('/^[+-]?\d+$/', $value) === 1 ? (int) $value : null;
    }
}
