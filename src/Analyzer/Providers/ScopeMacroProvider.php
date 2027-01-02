<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\ReflectionTypeHelper;
use CalebDW\MagoLaravel\Support\ScopeMacroHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\UndeclaredReturnTypeProvider;
use ReflectionFunction;

use function array_slice;

/**
 * Types `Post::query()->withArchived()` when a global scope of the model adds that method to the query.
 */
final class ScopeMacroProvider implements
    CallableSignatureProvider,
    MethodReturnTypeProvider,
    UndeclaredReturnTypeProvider
{
    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly ScopeMacroHelper $macros,
        private readonly ReflectionTypeHelper $types,
        private readonly bool $forwardModelCalls,
    ) {}

    public function getTargets(): array
    {
        $targets = [MethodTarget::allMethods(Builder::class), MethodTarget::allMethods(Relation::class)];
        if ($this->forwardModelCalls) {
            $targets[] = MethodTarget::allMethods(Model::class);
        }

        return $targets;
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $receiver = $context->invocation->receiverType->atomicTypes[0] ?? null;
        $macro = $receiver === null ? null : $this->find($receiver, $context->invocation->name, $context->codebase);
        if ($receiver === null || $macro === null) {
            return null;
        }

        $parameters = [];
        foreach (array_slice($macro->getParameters(), offset: 1) as $parameter) {
            $parameters[] = new CallableParameter(
                '$' . $parameter->getName(),
                $this->types->convert($parameter->getType(), Type::fromAtomic($receiver)),
                byReference: $parameter->isPassedByReference(),
                variadic: $parameter->isVariadic(),
                hasDefault: $parameter->isOptional() && !$parameter->isVariadic(),
            );
        }

        return new EffectiveCallableSignature(
            $parameters,
            displayName: Builder::class . '::' . $context->invocation->name,
        );
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $types = [];
        foreach ($context->invocation->receiverType->atomicTypes ?? [] as $receiver) {
            $macro = $this->find($receiver, $context->invocation->name, $context->codebase);
            if ($macro === null || !$receiver instanceof NamedObjectType) {
                return null;
            }

            $types[] = $this->types->convert($macro->getReturnType(), $this->calls->getForwarder(
                $receiver,
                $context->codebase,
            ));
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    private function find(AtomicType $receiver, string $method, Codebase $codebase): ?ReflectionFunction
    {
        $model = $receiver instanceof NamedObjectType ? $this->calls->getModel($receiver, $codebase) : null;
        if (!$receiver instanceof NamedObjectType || $model === null) {
            return null;
        }

        return $codebase->getDeclaringMethod($receiver->name, $method) === null
            ? $this->macros->find($model->name, $method)
            : null;
    }
}
