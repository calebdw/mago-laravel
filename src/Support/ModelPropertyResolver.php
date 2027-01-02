<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\Type;

use function array_key_exists;

/**
 * Finds the type of a model property, wherever Laravel gets it from.
 */
final class ModelPropertyResolver
{
    /** @var array<string, PropertyType|null> */
    private array $properties = [];

    public function __construct(
        private readonly ModelPropertyHelper $propertyHelper,
        private readonly ModelRelationHelper $relationHelper,
    ) {}

    /** Null when the property is documented, as Mago knows its type already. */
    public function getUndocumented(string $class, string $property, Codebase $codebase): ?PropertyType
    {
        $key = $class . '::' . $property;

        return array_key_exists($key, $this->properties)
            ? $this->properties[$key]
            : ($this->properties[$key] = $this->resolve($class, $property, $codebase));
    }

    public function getReadType(string $class, string $property, Codebase $codebase): ?Type
    {
        $documented = $codebase->getDeclaringMagicProperty($class, '$' . $property);

        return $documented === null
            ? $this->getUndocumented($class, $property, $codebase)?->readType
            : $documented->type?->type;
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
            ?? $this->getDynamic($class, $property)
        );
    }

    /** Neither a pivot nor the base model says which attributes it has. */
    private function getDynamic(string $class, string $property): ?PropertyType
    {
        return match (true) {
            $class === Model::class, $class === Pivot::class, $class === MorphPivot::class => new PropertyType(
                Type::mixed(),
                Type::mixed(),
            ),
            $property === 'pivot' => new PropertyType(Type::namedObject(Pivot::class), Type::mixed()),
            default => null,
        };
    }
}
