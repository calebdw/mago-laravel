<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ObjectProperty;
use Mago\Sdk\Analyzer\Type\ObjectShapeType;
use Mago\Sdk\Analyzer\TypeComparator;

use function array_filter;
use function array_values;

/**
 * Reads and adds the properties of a type like `User&object{pivot: Membership}`.
 */
final class ObjectShapeHelper
{
    /** Null when one of the types does not say what the property holds. */
    public static function getProperty(Type $object, string $name): ?Type
    {
        $types = [];
        foreach ($object->atomicTypes as $atomicType) {
            $property = self::getProperties($atomicType)[$name] ?? null;
            if ($property === null) {
                return null;
            }

            $types[] = $property->type;
        }

        return ArrayHelper::unique($types);
    }

    /**
     * Mago cannot widen a type it already knows, so a property that contradicts
     * the one the object has is left as it was.
     *
     * @param list<ObjectProperty> $properties
     */
    public static function add(NamedObjectType $object, array $properties, TypeComparator $types): Type
    {
        $all = self::getProperties($object);
        foreach ($properties as $property) {
            $known = $all[$property->name] ?? $property;
            $all[$property->name] = $types->isContainedBy($property->type, $known->type) ? $property : $known;
        }

        $others = array_filter(
            $object->intersections ?? [],
            static fn(AtomicType $intersection): bool => !$intersection instanceof ObjectShapeType,
        );
        $intersections = [new ObjectShapeType(array_values($all), sealed: true), ...array_values($others)];

        return Type::fromAtomic(
            new NamedObjectType($object->name, $object->parameters, null, false, false, $intersections, false),
        );
    }

    /** @return array<string, ObjectProperty> */
    private static function getProperties(AtomicType $object): array
    {
        $properties = [];
        foreach ($object instanceof NamedObjectType ? $object->intersections ?? [] : [] as $shape) {
            $known = $shape instanceof ObjectShapeType ? $shape->properties : [];
            foreach ($known as $property) {
                $properties[$property->name] = $property;
            }
        }

        return $properties;
    }
}
