<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ConfigHelper;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Config;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

final class ConfigMethodProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ConfigHelper $config,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([Repository::class, Config::class] as $class) {
            foreach (['get', 'array', 'collection'] as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return match ($context->invocation->name) {
            'get' => $this->config->getValueType($context->invocation, $context->types),
            'array' => $this->config->getArrayType($context->invocation),
            'collection' => $this->config->getCollectionType($context->invocation),
            default => null,
        };
    }
}
