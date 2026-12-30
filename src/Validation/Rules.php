<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

/**
 * The fields of one set of rules.
 */
final class Rules
{
    /**
     * @param array<array-key, Field> $fields Keyed by path, like `author.name`.
     * @param bool $open Whether there are rules that could not be read, so the data can hold other keys.
     */
    public function __construct(
        public readonly array $fields,
        public readonly bool $open = false,
    ) {}
}
