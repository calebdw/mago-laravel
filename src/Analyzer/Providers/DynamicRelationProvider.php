<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\DynamicRelationHelper;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\InvocationKind;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\UndeclaredReturnTypeProvider;

use function count;

/**
 * Types calls to the relations that `resolveRelationUsing()` adds.
 */
final class DynamicRelationProvider implements
    CallableSignatureProvider,
    MethodReturnTypeProvider,
    UndeclaredReturnTypeProvider
{
    public function __construct(
        private readonly DynamicRelationHelper $relations,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::allMethods(Model::class)];
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $invocation = $context->invocation;

        return (
            $this->find($invocation) === null
                ? null
                : new EffectiveCallableSignature([], displayName: 'Model::' . $invocation->name)
        );
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $relation = $this->find($context->invocation);

        return $relation === null ? null : Type::fromAtomic($relation);
    }

    private function find(Invocation $invocation): ?NamedObjectType
    {
        $models = $invocation->receiverType->atomicTypes ?? [];
        $model = $models[0] ?? null;

        return count($models) === 1
        && $model instanceof NamedObjectType
        && $invocation->kind !== InvocationKind::StaticMethod
            ? $this->relations->find($model->name, $invocation->name)
            : null;
    }
}
