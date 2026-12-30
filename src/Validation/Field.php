<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use Mago\Sdk\Analyzer\Type;

/**
 * What the rules of one field say about its value.
 */
final class Field
{
    /**
     * @param bool $strippable Whether `validated()` drops the field when it has rules for its children.
     * @param bool $excludable Whether a rule can leave the field out.
     */
    public function __construct(
        public readonly Type $type,
        public readonly bool $required = false,
        public readonly bool $nullable = false,
        public readonly bool $strippable = false,
        public readonly bool $excludable = false,
    ) {}
}
