<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\Application;
use Illuminate\Container\Container;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Throwable;

use function array_key_exists;
use function is_object;

/**
 * Types `$app->config`, which Laravel reads from the container.
 */
final class ContainerPropertyProvider implements PropertyTypeProvider
{
    /** @var array<string, string|null> */
    private array $classes = [];

    public function __construct(
        private readonly Application $application,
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

        $class = array_key_exists($name, $this->classes)
            ? $this->classes[$name]
            : ($this->classes[$name] = $this->resolve($name));

        return $class === null ? null : new PropertyType(Type::namedObject($class), Type::mixed());
    }

    private function resolve(string $name): ?string
    {
        try {
            $application = $this->application->boot();
            /** @var mixed $instance */
            $instance = $application->bound($name) ? $application->make($name) : null;
        } catch (Throwable) {
            return null;
        }

        return is_object($instance) ? $instance::class : null;
    }
}
