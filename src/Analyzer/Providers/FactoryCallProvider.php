<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\UndeclaredReturnTypeProvider;
use Throwable;

use function class_uses_recursive;
use function in_array;
use function is_a;
use function substr;

/**
 * Types `hasPosts()`, `forUser()` and `trashed()` on a factory.
 */
final class FactoryCallProvider implements
    CallableSignatureProvider,
    MethodReturnTypeProvider,
    UndeclaredReturnTypeProvider
{
    public function getTargets(): array
    {
        return [MethodTarget::allMethods(Factory::class)];
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        if ($this->find($context->invocation, $context->codebase) === null) {
            return null;
        }

        return new EffectiveCallableSignature([
            new CallableParameter('$parameters', Type::mixed(), variadic: true),
        ], displayName: 'Factory::' . $context->invocation->name);
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $factory = $this->find($context->invocation, $context->codebase);

        return $factory === null ? null : Type::fromAtomic($factory);
    }

    private function find(Invocation $invocation, Codebase $codebase): ?NamedObjectType
    {
        $factory = $invocation->receiverType->atomicTypes[0] ?? null;
        if (!$factory instanceof NamedObjectType || !is_a($factory->name, Factory::class, allow_string: true)) {
            return null;
        }

        $model = $this->getModel($factory->name);
        if ($model === null) {
            return null;
        }

        $matches = $invocation->name === 'trashed'
            ? in_array(SoftDeletes::class, class_uses_recursive($model), strict: true)
            : Str::startsWith($invocation->name, ['has', 'for'])
            && $codebase->getDeclaringMethod($model, substr($invocation->name, offset: 3)) !== null;

        return $matches ? $factory : null;
    }

    private function getModel(string $factory): ?string
    {
        if ($factory === Factory::class || !is_a($factory, Factory::class, allow_string: true)) {
            return null;
        }

        try {
            return $factory::new()->modelName();
        } catch (Throwable) {
            return null;
        }
    }
}
