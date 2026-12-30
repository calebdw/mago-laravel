<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ModelPropertyResolver;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\PropertyAccess;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ObjectShapeType;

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
        $shape = $this->getFromShape($context->access);
        if ($shape !== null) {
            return new PropertyType($shape);
        }

        return $this->properties->getUndocumented(
            $context->access->class,
            $context->access->property,
            $context->codebase,
        );
    }

    /** A relation adds its pivot to the models it returns, as in `User&object{pivot: Membership}`. */
    private function getFromShape(PropertyAccess $access): ?Type
    {
        foreach ($access->receiverType->atomicTypes as $model) {
            foreach ($model instanceof NamedObjectType ? $model->intersections ?? [] : [] as $shape) {
                foreach ($shape instanceof ObjectShapeType ? $shape->properties : [] as $property) {
                    if ($property->name === $access->property) {
                        return $property->type;
                    }
                }
            }
        }

        return null;
    }
}
