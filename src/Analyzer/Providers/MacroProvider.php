<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\Macro;
use CalebDW\MagoLaravel\Support\MacroHelper;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use CalebDW\MagoLaravel\Support\ReflectionTypeHelper;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\UndeclaredReturnTypeProvider;
use ReflectionParameter;

use function array_map;
use function is_a;

final class MacroProvider implements CallableSignatureProvider, MethodReturnTypeProvider, UndeclaredReturnTypeProvider
{
    public function __construct(
        private readonly MacroHelper $macros,
        private readonly ReflectionTypeHelper $types,
        private readonly ModelBuilderHelper $builderHelper,
    ) {}

    public function getTargets(): array
    {
        return [new MethodTarget('*', '*')];
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $receiver = $context->invocation->receiverType->atomicTypes[0] ?? null;
        $macro = $receiver === null ? null : $this->find($receiver, $context->invocation);
        if ($macro === null) {
            return null;
        }

        return new EffectiveCallableSignature(
            array_map(
                fn(ReflectionParameter $parameter): CallableParameter => new CallableParameter(
                    '$' . $parameter->getName(),
                    $this->types->convert($parameter->getType(), Type::namedObject($macro->class)),
                    byReference: $parameter->isPassedByReference(),
                    variadic: $parameter->isVariadic(),
                    hasDefault: $parameter->isOptional() && !$parameter->isVariadic(),
                ),
                $macro->function->getParameters(),
            ),
            displayName: $macro->class . '::' . $context->invocation->name,
        );
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $types = [];
        foreach ($context->invocation->receiverType->atomicTypes ?? [] as $receiver) {
            $macro = $this->find($receiver, $context->invocation);
            if ($macro === null) {
                return null;
            }

            $self = $receiver instanceof NamedObjectType && is_a($receiver->name, Model::class, allow_string: true)
                ? $this->builderHelper->getBuilderType($receiver, $context->codebase)
                : Type::fromAtomic($receiver);
            $types[] = $macro->forwarded ? $self : $this->types->convert($macro->function->getReturnType(), $self);
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    private function find(AtomicType $receiver, Invocation $invocation): ?Macro
    {
        return $receiver instanceof NamedObjectType ? $this->macros->find($receiver->name, $invocation->name) : null;
    }
}
