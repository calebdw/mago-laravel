<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Type;

final class BuilderCall
{
    public function __construct(
        public readonly EffectiveCallableSignature $signature,
        public readonly Type $returnType,
    ) {}
}
