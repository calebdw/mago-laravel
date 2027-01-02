<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\BuilderCall;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\UndeclaredReturnTypeProvider;

/**
 * Types the calls only `__call()` knows about: scopes, dynamic wheres and the
 * methods of a custom builder.
 */
final class BuilderCallProvider implements
    CallableSignatureProvider,
    MethodReturnTypeProvider,
    UndeclaredReturnTypeProvider
{
    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly bool $forwardModelCalls,
    ) {}

    public function getTargets(): array
    {
        $targets = [
            MethodTarget::allMethods(Builder::class),
            MethodTarget::allMethods(BuilderContract::class),
            MethodTarget::allMethods(Relation::class),
        ];
        if ($this->forwardModelCalls) {
            $targets[] = MethodTarget::allMethods(Model::class);
        }

        return $targets;
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $calls = $this->find($context->invocation, $context->codebase);

        return $calls === [] ? null : $calls[0]->signature;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $types = [];
        foreach ($this->find($context->invocation, $context->codebase) as $call) {
            $types[] = $call->returnType;
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    /** @return list<BuilderCall> */
    private function find(Invocation $invocation, Codebase $codebase): array
    {
        $calls = [];
        foreach ($invocation->receiverType->atomicTypes ?? [] as $receiver) {
            $call = $this->calls->find($receiver, $invocation->name, $codebase);
            if ($call === null) {
                return [];
            }

            $calls[] = $call;
        }

        return $calls;
    }
}
