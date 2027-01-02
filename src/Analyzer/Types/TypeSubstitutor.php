<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Types;

use Closure;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\CallableSignature;
use Mago\Sdk\Analyzer\Type\CallableType;
use Mago\Sdk\Analyzer\Type\ConditionalType;
use Mago\Sdk\Analyzer\Type\IterableType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListElement;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ReferenceType;

use function array_map;

/**
 * Rewrites a type from the inside out.
 */
final class TypeSubstitutor
{
    /**
     * @param Closure(AtomicType): ?Type $replace Returns null to keep the type.
     */
    public static function map(Type $type, Closure $replace): Type
    {
        $types = [];
        foreach ($type->atomicTypes as $atomicType) {
            $mapped = self::mapChildren($atomicType, $replace);
            $types[] = $replace($mapped) ?? Type::fromAtomic($mapped);
        }

        return TypeParser::union(...$types);
    }

    /** @param Closure(AtomicType): ?Type $replace */
    private static function mapChildren(AtomicType $type, Closure $replace): AtomicType
    {
        $map = static fn(?Type $child): ?Type => $child === null ? null : self::map($child, $replace);

        return match (true) {
            $type instanceof NamedObjectType && $type->parameters !== null => new NamedObjectType(
                $type->name,
                array_map(static fn(Type $parameter): Type => self::map($parameter, $replace), $type->parameters),
                $type->variances,
                $type->static,
                $type->isThis,
                $type->intersections,
                $type->remappedParameters,
            ),
            $type instanceof ListType => new ListType(
                self::map($type->elementType, $replace),
                $type->knownElements === null
                    ? null
                    : array_map(
                        static fn(ListElement $element): ListElement => new ListElement(
                            $element->index,
                            $element->optional,
                            self::map($element->type, $replace),
                        ),
                        $type->knownElements,
                    ),
                $type->knownCount,
                $type->nonEmpty,
            ),
            $type instanceof KeyedArrayType => new KeyedArrayType(
                $type->knownItems === null
                    ? null
                    : array_map(
                        static fn(ArrayItem $item): ArrayItem => new ArrayItem(
                            $item->key,
                            $item->optional,
                            self::map($item->type, $replace),
                        ),
                        $type->knownItems,
                    ),
                $map($type->keyType),
                $map($type->valueType),
                $type->nonEmpty,
            ),
            $type instanceof IterableType => new IterableType(
                self::map($type->keyType, $replace),
                self::map($type->valueType, $replace),
                $type->intersections,
            ),
            default => self::mapDocumented($type, $replace),
        };
    }

    /**
     * What only a PHPDoc can have.
     *
     * @param Closure(AtomicType): ?Type $replace
     */
    private static function mapDocumented(AtomicType $type, Closure $replace): AtomicType
    {
        return match (true) {
            $type instanceof CallableType && $type->signature !== null => new CallableType(
                self::mapSignature($type->signature, $replace),
                alias: null,
            ),
            $type instanceof ConditionalType => new ConditionalType(
                self::map($type->subject, $replace),
                self::map($type->target, $replace),
                self::map($type->then, $replace),
                self::map($type->otherwise, $replace),
                $type->negated,
            ),
            $type instanceof ReferenceType && $type->parameters !== null => new ReferenceType(
                $type->kind,
                $type->name,
                array_map(static fn(Type $parameter): Type => self::map($parameter, $replace), $type->parameters),
                $type->variances,
                $type->intersections,
                $type->member,
                $type->selector,
                $type->fallback,
            ),
            default => $type,
        };
    }

    /** @param Closure(AtomicType): ?Type $replace */
    private static function mapSignature(CallableSignature $signature, Closure $replace): CallableSignature
    {
        return new CallableSignature(
            $signature->pure,
            $signature->closure,
            array_map(
                static fn(CallableParameter $parameter): CallableParameter => new CallableParameter(
                    $parameter->name,
                    $parameter->type === null ? null : self::map($parameter->type, $replace),
                    byReference: $parameter->byReference,
                    variadic: $parameter->variadic,
                    hasDefault: $parameter->hasDefault,
                ),
                $signature->parameters,
            ),
            $signature->returnType === null ? null : self::map($signature->returnType, $replace),
            $signature->source,
            $signature->constraints,
            $signature->static,
            $signature->pureBody,
        );
    }
}
