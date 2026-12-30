<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use Mago\Sdk\Analyzer\Type;

/**
 * What the rules of an array's children make of it.
 */
final class Shape
{
    /**
     * @param Type|null $item The type of its items, when they share the rules of a `*`.
     * @param bool $anyKept Whether some child is always there.
     * @param bool $allKeepParent Whether no child can take the array with it when it is not sent.
     * @param bool $keepsList Whether a list stays a list.
     */
    public function __construct(
        public readonly Type $type,
        public readonly ?Type $item = null,
        public readonly bool $anyKept = false,
        public readonly bool $allKeepParent = true,
        public readonly bool $keepsList = true,
    ) {}
}
