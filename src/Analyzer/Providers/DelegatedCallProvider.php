<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\BuilderCall;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\DelegateHelper;
use Faker\Generator;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Manager;
use Illuminate\Support\MultipleInstanceManager;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\UndeclaredReturnTypeProvider;

/**
 * Types the calls that end up at another object: the one a contract is bound
 * to, the root of a facade, the driver of a manager or a provider of Faker.
 */
final class DelegatedCallProvider implements
    CallableSignatureProvider,
    MethodReturnTypeProvider,
    UndeclaredReturnTypeProvider
{
    public function __construct(
        private readonly DelegateHelper $delegates,
        private readonly BuilderCallHelper $calls,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::allMethods('Illuminate\\Contracts\\*'),
            MethodTarget::allMethods(Facade::class),
            MethodTarget::allMethods(Generator::class),
            MethodTarget::allMethods(Manager::class),
            MethodTarget::allMethods(MultipleInstanceManager::class),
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
        if (!$receiver instanceof NamedObjectType) {
            return null;
        }

        $method = $this->delegates->findMethod($receiver->name, $invocation->name, $codebase);

        return $method === null ? null : $this->calls->describe($method, $receiver, $codebase);
    }
}
