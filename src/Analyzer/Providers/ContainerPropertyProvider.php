<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ContainerHelper;
use Illuminate\Container\Container;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * Types `$app->config`, which Laravel reads from the container.
 */
final class ContainerPropertyProvider implements PropertyTypeProvider
{
    public function __construct(
        private readonly ContainerHelper $container,
    ) {}

    public function getTargets(): array
    {
        return [PropertyTarget::allProperties(Container::class)];
    }

    public function getPropertyType(PropertyTypeProviderContext $context): ?PropertyType
    {
        $name = $context->access->property;
        if ($context->codebase->propertyExists($context->access->class, '$' . $name)) {
            return null;
        }

        $type = $this->container->getBound($name);

        return $type === null ? null : new PropertyType($type, Type::mixed());
    }
}
