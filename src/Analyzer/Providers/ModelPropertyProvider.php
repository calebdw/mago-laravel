<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ModelPropertyHelper;
use CalebDW\MagoLaravel\Support\ModelRelationHelper;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;

use function array_key_exists;

final class ModelPropertyProvider implements PropertyTypeProvider
{
    /** @var array<string, PropertyType|null> */
    private array $properties = [];

    public function __construct(
        private readonly ModelPropertyHelper $propertyHelper,
        private readonly ModelRelationHelper $relationHelper,
    ) {}

    public function getTargets(): array
    {
        return [PropertyTarget::allProperties(Model::class)];
    }

    public function getPropertyType(PropertyTypeProviderContext $context): ?PropertyType
    {
        $class = $context->access->class;
        $property = $context->access->property;
        $key = $class . '::' . $property;

        return array_key_exists($key, $this->properties)
            ? $this->properties[$key]
            : ($this->properties[$key] = $this->resolve($class, $property, $context->codebase));
    }

    private function resolve(string $class, string $property, Codebase $codebase): ?PropertyType
    {
        // Metadata keys properties by their variable name, `$` included.
        $variable = '$' . $property;
        if ($codebase->propertyExists($class, $variable) || $codebase->magicPropertyExists($class, $variable)) {
            return null;
        }

        return (
            $this->propertyHelper->getAccessor($class, $property, $codebase)
            ?? $this->propertyHelper->getColumn($class, $property, $codebase)
            ?? $this->relationHelper->getProperty($class, $property, $codebase)
        );
    }
}
