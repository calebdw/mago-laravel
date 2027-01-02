<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ModelPropertyResolver;
use CalebDW\MagoLaravel\Support\ObjectShapeHelper;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;

final class ModelPropertyProvider implements PropertyTypeProvider
{
    public function __construct(
        private readonly ModelPropertyResolver $properties,
    ) {}

    public function getTargets(): array
    {
        return [PropertyTarget::allProperties(Model::class)];
    }

    public function getPropertyType(PropertyTypeProviderContext $context): ?PropertyType
    {
        // A relation adds its pivot to the models it returns, as in `User&object{pivot: Membership}`.
        $shape = ObjectShapeHelper::getProperty($context->access->receiverType, $context->access->property);
        if ($shape !== null) {
            return new PropertyType($shape);
        }

        return $this->properties->getUndocumented(
            $context->access->class,
            $context->access->property,
            $context->codebase,
        );
    }
}
