<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ModelPropertyResolver;
use CalebDW\MagoLaravel\Support\ResourceHelper;
use Illuminate\Http\Resources\Json\JsonResource;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * Reads the properties of a resource from what it wraps, be it an API or a Nova resource.
 */
final class ResourcePropertyProvider implements PropertyTypeProvider
{
    public function __construct(
        private readonly ModelPropertyResolver $properties,
        private readonly ResourceHelper $resources,
    ) {}

    public function getTargets(): array
    {
        return [
            PropertyTarget::allProperties(JsonResource::class),
            PropertyTarget::allProperties(ResourceHelper::NOVA),
        ];
    }

    public function getPropertyType(PropertyTypeProviderContext $context): ?PropertyType
    {
        $class = $context->access->class;
        $property = $context->access->property;
        $codebase = $context->codebase;
        if (
            $codebase->propertyExists($class, '$' . $property)
            || $codebase->magicPropertyExists($class, '$' . $property)
        ) {
            return null;
        }

        $wrapped = $this->resources->getWrapped($class, $codebase);
        if ($wrapped === []) {
            return new PropertyType(Type::mixed());
        }

        if ($property === 'resource') {
            return new PropertyType(TypeParser::plainObject($wrapped[0]), Type::mixed());
        }

        foreach ($wrapped as $candidate) {
            $type =
                $this->properties->getReadType($candidate, $property, $codebase)
                ?? $codebase->getDeclaringProperty($candidate, '$' . $property)?->type?->type;
            if ($type !== null) {
                return new PropertyType($type);
            }
        }

        return null;
    }
}
