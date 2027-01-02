<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\Application;
use CalebDW\MagoLaravel\Support\BuilderCall;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\MethodHelper;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\Visibility;
use Mago\Sdk\Analyzer\UndeclaredReturnTypeProvider;
use Throwable;

/**
 * Knows what the query builder of your connection can do on top of Laravel's own.
 */
final class ConnectionBuilderProvider implements
    CallableSignatureProvider,
    MethodReturnTypeProvider,
    UndeclaredReturnTypeProvider
{
    private ?string $builder = null;

    public function __construct(
        private readonly Application $application,
        private readonly MethodHelper $methods,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::allMethods(Builder::class),
            MethodTarget::allMethods(EloquentBuilder::class),
            MethodTarget::allMethods(Relation::class),
        ];
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        return $this->find($context->invocation, $context->codebase)?->signature;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return $this->find($context->invocation, $context->codebase)?->returnType;
    }

    private function find(Invocation $invocation, Codebase $codebase): ?BuilderCall
    {
        $receiver = $invocation->receiverType->atomicTypes[0] ?? null;

        return $receiver instanceof NamedObjectType ? $this->describe($receiver, $invocation->name, $codebase) : null;
    }

    private function describe(NamedObjectType $receiver, string $name, Codebase $codebase): ?BuilderCall
    {
        $method = $this->findMethod($receiver->name, $name, $codebase);
        if ($method === null) {
            return null;
        }

        $call = $this->methods->describe($method, $receiver, $codebase);

        return BuilderCallHelper::returnsItself($call->returnType, $this->getBuilder())
            ? new BuilderCall($call->signature, Type::fromAtomic($receiver))
            : $call;
    }

    private function findMethod(string $class, string $name, Codebase $codebase): ?FunctionLikeMetadata
    {
        foreach ([Builder::class, $class] as $known) {
            if ($codebase->getDeclaringMethod($known, $name) !== null) {
                return null;
            }
        }

        $method = $codebase->getDeclaringMethod($this->getBuilder(), $name);

        return $method?->visibility === Visibility::Public ? $method : null;
    }

    private function getBuilder(): string
    {
        return $this->builder ??= $this->resolveBuilder();
    }

    private function resolveBuilder(): string
    {
        try {
            return $this->application->boot()->make(DatabaseManager::class)->query()::class;
        } catch (Throwable) {
            return Builder::class;
        }
    }
}
