<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

/**
 * A relation a model was expected to have.
 */
final class MissingRelation
{
    public function __construct(
        public readonly string $model,
        public readonly string $relation,
    ) {}
}
