<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\BuilderCall;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use Illuminate\Database\Eloquent\Model;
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

use function array_map;
use function is_a;

/**
 * Types `$user->increment()` and the like, which are protected methods that
 * `Model::__call()` opens up to everyone.
 */
final class ModelCounterProvider implements CallableSignatureProvider, MethodReturnTypeProvider
{
    private const METHODS = [
        'increment',
        'decrement',
        'incrementQuietly',
        'decrementQuietly',
        'incrementEach',
        'decrementEach',
        'incrementEachQuietly',
        'decrementEachQuietly',
    ];

    public function __construct(
        private readonly BuilderCallHelper $calls,
    ) {}

    public function getTargets(): array
    {
        return array_map(static fn(string $method): MethodTarget => MethodTarget::exact(
            Model::class,
            $method,
        ), self::METHODS);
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
        $model = $invocation->receiverType->atomicTypes[0] ?? null;

        return $model instanceof NamedObjectType && is_a($model->name, Model::class, allow_string: true)
            ? $this->calls->findModelMethod($model, $invocation->name, $codebase)
            : null;
    }
}
