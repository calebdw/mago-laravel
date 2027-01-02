<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use Illuminate\Support\Str;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

use function strcasecmp;

/**
 * Types the computed properties of a Livewire component.
 */
final class LivewirePropertyProvider implements PropertyTypeProvider
{
    private const string COMPONENT = 'Livewire\Component';
    private const string COMPUTED = 'Livewire\Attributes\Computed';

    public function getTargets(): array
    {
        return [PropertyTarget::allProperties(self::COMPONENT)];
    }

    public function getPropertyType(PropertyTypeProviderContext $context): ?PropertyType
    {
        $class = $context->access->class;
        $property = $context->access->property;
        $codebase = $context->codebase;
        if ($codebase->propertyExists($class, '$' . $property)) {
            return null;
        }

        $legacy = $codebase->getDeclaringMethod($class, 'get' . Str::studly($property) . 'Property');
        if ($legacy !== null) {
            return new PropertyType($legacy->returnType->type ?? Type::mixed());
        }

        // A component may have `user_count` or `userCount` for the same method.
        $method = $codebase->getDeclaringMethod($class, $property) ?? $codebase->getDeclaringMethod(
            $class,
            Str::camel($property),
        );
        foreach ($method->attributes ?? [] as $attribute) {
            if (strcasecmp($attribute->name, self::COMPUTED) === 0) {
                return new PropertyType($method->returnType->type ?? Type::mixed());
            }
        }

        return null;
    }
}
