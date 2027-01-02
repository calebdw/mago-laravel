<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ArrayHelper;
use CalebDW\MagoLaravel\Support\ManagerHelper;
use CalebDW\MagoLaravel\Support\RowHelper;
use Illuminate\Support\Manager;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

/**
 * Types `$payments->driver('stripe')` with what `createStripeDriver()` returns.
 */
final class ManagerDriverProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ManagerHelper $managers,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::exact(Manager::class, 'driver')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        if (($invocation->declaringClass ?? Manager::class) !== Manager::class) {
            return null;
        }

        $argument = $invocation->getArgument(0, '$driver', 'driver');
        $names = $argument === null ? Type::null() : $argument->type;
        $types = [];
        foreach ($invocation->receiverType->atomicTypes ?? [] as $manager) {
            foreach ($names->atomicTypes ?? [] as $name) {
                $driver = Type::fromAtomic($name)->getLiteralString();
                $type =
                    $manager instanceof NamedObjectType && ($driver !== null || RowHelper::isNull($name))
                        ? $this->managers->getDriver($manager->name, $driver, $context->codebase)
                        : null;
                if ($type === null) {
                    return null;
                }

                $types[] = $type;
            }
        }

        return ArrayHelper::unique($types);
    }
}
