<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\CallableSignature;
use Mago\Sdk\Analyzer\Type\CallableType;

use function array_map;
use function preg_match;

/**
 * Describes a method whose closure gets something that depends on the call.
 */
final class ClosureSignatureHelper
{
    /** Mago asks for the signature before it types the arguments, so only their source is known. */
    public static function isClosure(Invocation $invocation, int $index, string $name): bool
    {
        $expression = $invocation->getArgument($index, '$' . $name, $name)->expression ?? '';

        return preg_match('/^\s*(?:static\s+)?(?:fn|function)\b/i', $expression) === 1;
    }

    public static function getLiteral(Invocation $invocation, int $index, string $name): ?string
    {
        $matches = [];
        $expression = $invocation->getArgument($index, '$' . $name, $name)->expression ?? '';

        return preg_match('/^([\'"])([\w.]+)\1$/', $expression, $matches) === 1 ? $matches[2] : null;
    }

    /** @param string $closure The name of the parameter that takes the closure. */
    public static function create(
        Invocation $invocation,
        Codebase $codebase,
        string $closure,
        Type $argument,
    ): ?EffectiveCallableSignature {
        $method = $codebase->getDeclaringMethod((string) $invocation->declaringClass, $invocation->name);
        if ($method === null) {
            return null;
        }

        $signature = new CallableSignature(
            pure: false,
            closure: true,
            parameters: [new CallableParameter('$value', $argument)],
            returnType: Type::mixed(),
            source: null,
            constraints: [],
        );
        $type = Type::fromAtomic(new CallableType($signature, alias: null));

        return new EffectiveCallableSignature(
            array_map(
                static fn(ParameterMetadata $parameter): CallableParameter => new CallableParameter(
                    $parameter->name,
                    $parameter->name === '$' . $closure ? $type : $parameter->type?->type,
                    hasDefault: $parameter->flags->contains(MetadataFlags::HAS_DEFAULT),
                ),
                $method->parameters,
            ),
            displayName: $method->originalName,
        );
    }
}
