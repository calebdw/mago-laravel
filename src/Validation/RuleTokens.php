<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use function array_intersect;
use function in_array;

/**
 * The rules of one field, taken apart.
 */
final class RuleTokens
{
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
}
