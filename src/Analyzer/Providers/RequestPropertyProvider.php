<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ObjectShapeHelper;
use CalebDW\MagoLaravel\Support\ValidationHelper;
use Illuminate\Http\Request;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * Accepts the input and route parameters a request exposes as properties.
 */
final class RequestPropertyProvider implements PropertyTypeProvider
{
    public function __construct(
        private readonly ValidationHelper $validation,
    ) {}

    public function getTargets(): array
    {
        return [PropertyTarget::allProperties(Request::class)];
    }

    public function getPropertyType(PropertyTypeProviderContext $context): ?PropertyType
    {
        $class = $context->access->class;
        $property = '$' . $context->access->property;

        return $context->codebase->propertyExists($class, $property)
        || $context->codebase->magicPropertyExists($class, $property)
            ? null
            : new PropertyType(
                ObjectShapeHelper::getProperty($context->access->receiverType, $context->access->property)
                ?? $this->validation->getInputType($class, $context->access->property)
                ?? Type::mixed(),
            );
    }
}
