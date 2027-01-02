<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ContainerHelper;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * Types `app('auth')` and `resolve('auth')`.
 */
final class ContainerFunctionProvider implements FunctionReturnTypeProvider
{
    public function __construct(
        private readonly ContainerHelper $container,
    ) {}

    public function getTargets(): array
    {
        return [FunctionTarget::exact('app'), FunctionTarget::exact('resolve')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return $this->container->getMade($context->invocation->arguments[0]->type ?? null);
    }
}
