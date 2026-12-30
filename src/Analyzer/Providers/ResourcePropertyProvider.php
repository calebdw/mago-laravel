<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ExtendsHelper;
use CalebDW\MagoLaravel\Support\ModelPropertyResolver;
use Illuminate\Http\Resources\Json\JsonResource;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function is_a;

/**
 * Reads the properties of a resource from what it wraps, be it an API or a Nova resource.
 */
final class ResourcePropertyProvider implements PropertyTypeProvider
{
    private const NOVA = 'Laravel\Nova\Resource';

    public function __construct(
        private readonly ModelPropertyResolver $properties,
        private readonly ExtendsHelper $extends,
    ) {}

    public function getTargets(): array
    {
        return [PropertyTarget::allProperties(JsonResource::class), PropertyTarget::allProperties(self::NOVA)];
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

        $wrapped = $this->getWrapped($class, $codebase);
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

    /** @return list<string> */
    private function getWrapped(string $class, Codebase $codebase): array
    {
        $wrapped = [];
        foreach ([JsonResource::class, self::NOVA] as $ancestor) {
            $argument = is_a($class, $ancestor, allow_string: true)
                ? $this->extends->getArgument($class, $ancestor)
                : null;
            if ($argument !== null && $codebase->classLikeExists($argument)) {
                $wrapped[] = $argument;
            }
        }

        foreach ($codebase->getClass($class)->mixins ?? [] as $mixin) {
            foreach ($mixin->atomicTypes as $atomicType) {
                if (!$atomicType instanceof NamedObjectType) {
                    continue;
                }

                $wrapped[] = $atomicType->name;
            }
        }

        return $wrapped;
    }
}
