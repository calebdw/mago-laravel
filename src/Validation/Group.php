<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use Mago\Sdk\Analyzer\Type;

/**
 * One key of the validated data, together with everything below it.
 */
final class Group
{
    public function __construct(
        public readonly Type $type,
        public readonly bool $kept,
        public readonly bool $keptWhenSent,
        public readonly bool $keepsParent,
    ) {}
}
