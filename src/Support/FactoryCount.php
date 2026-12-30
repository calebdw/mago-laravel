<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\IntegerType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;

use function array_filter;
use function array_map;
use function array_values;

/**
 * Remembers in the type of a factory whether it makes one model or several.
 */
final class FactoryCount
{
    /** An interface that only exists during the analysis. */
    private const MARKER = 'CalebDW\MagoLaravel\Stubs\CountedFactory';

    public static function apply(Type $factory, Type $count): Type
    {
        $atomicType = $count->atomicTypes[0];

        return match (true) {
            $atomicType instanceof ScalarType && $atomicType->refinement instanceof IntegerType
                => self::mark($factory, [self::marker()]),
            $atomicType instanceof SimpleAtomicType && $atomicType->kind === SimpleAtomicTypeKind::Null
                => self::mark($factory, []),
            default => $factory,
        };
    }

    public static function isCounted(NamedObjectType $factory): bool
    {
        foreach ($factory->intersections ?? [] as $intersection) {
            if (self::isMarker($intersection)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<AtomicType> $markers */
    private static function mark(Type $factory, array $markers): Type
    {
        return Type::fromAtomics(...array_map(static function (AtomicType $type) use ($markers): AtomicType {
            if (!$type instanceof NamedObjectType) {
                return $type;
            }

            $intersections = [
                ...array_values(array_filter(
                    $type->intersections ?? [],
                    static fn(AtomicType $intersection): bool => !self::isMarker($intersection),
                )),
                ...$markers,
            ];

            return new NamedObjectType(
                $type->name,
                $type->parameters,
                $type->variances,
                $type->static,
                $type->isThis,
                $intersections === [] ? null : $intersections,
                $type->remappedParameters,
            );
        }, $factory->atomicTypes));
    }

    private static function marker(): NamedObjectType
    {
        return new NamedObjectType(self::MARKER, null, null, false, false, null, false);
    }

    private static function isMarker(AtomicType $type): bool
    {
        return $type instanceof NamedObjectType && $type->name === self::MARKER;
    }
}
