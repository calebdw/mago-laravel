<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Analyzer\Types\TypeSubstitutor;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\CallableType;
use Mago\Sdk\Analyzer\Type\ClassLikeStringType;
use Mago\Sdk\Analyzer\Type\ConditionalType;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\VariableType;
use Mago\Sdk\Analyzer\TypeComparator;

use function class_exists;
use function interface_exists;
use function ltrim;

/**
 * Works out what a method returns for the arguments of one call, where Mago does not do so itself.
 */
final class CallResultHelper
{
    public static function resolve(
        Type $returnType,
        FunctionLikeMetadata $method,
        Invocation $invocation,
        TypeComparator $comparator,
    ): Type {
        $variables = [];
        $templates = [];
        foreach ($method->parameters as $index => $parameter) {
            $argument = $invocation->getArgument($index, $parameter->name, ltrim($parameter->name, characters: '$'));
            // What is left out is nearly always `null` by default.
            $type = $argument === null ? Type::null() : $argument->type ?? Type::mixed();
            $variables[$parameter->name] = $type;

            foreach ($argument === null ? [] : $parameter->type->type->atomicTypes ?? [] as $expected) {
                $returned = $expected instanceof CallableType ? $expected->signature?->returnType : null;
                foreach ($returned->atomicTypes ?? [] as $member) {
                    $result = $member instanceof GenericParameterType ? self::getReturned($type) : null;
                    if ($member instanceof GenericParameterType && $result !== null) {
                        $templates[$member->name] = $result;
                    }
                }

                $template = self::getTemplate($expected);
                $given = $expected instanceof ScalarType ? self::getInstance($type) : $type;
                if ($template !== null && $given !== null) {
                    $templates[$template] = $given;
                }
            }
        }

        $known = TypeSubstitutor::map($returnType, static fn(AtomicType $type): ?Type => match (true) {
            $type instanceof GenericParameterType => $templates[$type->name] ?? null,
            $type instanceof VariableType => $variables[$type->name] ?? null,
            default => null,
        });

        return self::select($known, $comparator);
    }

    /** Picks the side of each condition that holds, or both when there is no telling. */
    public static function select(Type $type, TypeComparator $comparator): Type
    {
        $types = [];
        foreach ($type->atomicTypes as $atomicType) {
            if (!$atomicType instanceof ConditionalType) {
                $types[] = Type::fromAtomic($atomicType);

                continue;
            }

            [$met, $unmet] = $atomicType->negated
                ? [$atomicType->otherwise, $atomicType->then]
                : [$atomicType->then, $atomicType->otherwise];
            $types[] = match (true) {
                $comparator->isContainedBy($atomicType->subject, $atomicType->target) => self::select(
                    $met,
                    $comparator,
                ),
                $comparator->canBeIdentical($atomicType->subject, $atomicType->target) => TypeParser::union(
                    self::select($met, $comparator),
                    self::select($unmet, $comparator),
                ),
                default => self::select($unmet, $comparator),
            };
        }

        return TypeParser::union(...$types);
    }

    /** What the closure in an argument returns. */
    public static function getReturned(?Type $type): ?Type
    {
        foreach ($type->atomicTypes ?? [] as $atomicType) {
            if ($atomicType instanceof CallableType) {
                return $atomicType->signature?->returnType;
            }
        }

        return null;
    }

    /** The template in `T` or `class-string<T>`. */
    private static function getTemplate(AtomicType $type): ?string
    {
        if ($type instanceof GenericParameterType) {
            return $type->name;
        }

        return $type instanceof ScalarType && $type->refinement instanceof ClassLikeStringType
            ? $type->refinement->parameterName
            : null;
    }

    /** What `new` makes of each of these classes. */
    private static function getInstance(Type $type): ?Type
    {
        $types = [];
        foreach ($type->atomicTypes as $atomicType) {
            $class = Type::fromAtomic($atomicType)->getLiteralString();
            $refinement = $atomicType instanceof ScalarType ? $atomicType->refinement : null;
            $constraint = $refinement instanceof ClassLikeStringType ? $refinement->constraint : null;
            if ($class === null && $constraint !== null) {
                $types[] = Type::fromAtomic($constraint);

                continue;
            }

            if ($class === null || !class_exists($class) && !interface_exists($class)) {
                return null;
            }

            $types[] = TypeParser::plainObject($class);
        }

        return TypeParser::union(...$types);
    }
}
