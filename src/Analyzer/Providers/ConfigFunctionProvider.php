<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ConfigHelper;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

final class ConfigFunctionProvider implements FunctionReturnTypeProvider
{
    public function __construct(
        private readonly ConfigHelper $config,
    ) {}

    public function getTargets(): array
    {
        return [FunctionTarget::exact('config')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return $this->config->getValueType($context->invocation, $context->types);
    }
}
