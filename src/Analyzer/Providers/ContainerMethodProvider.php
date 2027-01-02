<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ContainerHelper;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\Container as ContainerContract;
use Illuminate\Contracts\Foundation\Application as ApplicationContract;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\App;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Psr\Container\ContainerInterface;

/**
 * Types `App::make(Report::class)`, `$app->get('auth')` and `$app->environment()`.
 */
final class ContainerMethodProvider implements MethodReturnTypeProvider
{
    private const CLASSES = [
        App::class,
        Application::class,
        ApplicationContract::class,
        Container::class,
        ContainerContract::class,
        ContainerInterface::class,
    ];

    public function __construct(
        private readonly ContainerHelper $container,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach (self::CLASSES as $class) {
            foreach (['make', 'makeWith', 'get', 'offsetGet', 'environment'] as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        if ($invocation->name === 'environment') {
            return $invocation->arguments === [] ? Type::string() : Type::bool();
        }

        return $this->container->getMade($invocation->arguments[0]->type ?? null);
    }
}
