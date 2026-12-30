<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ClosureSignatureHelper;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Concerns\CanBeOneOfMany;
use Mago\Sdk\Analyzer\CallableSignatureOverride;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function is_a;

/**
 * Gives the closure of `ofMany()` a query for the related model.
 */
final class OneOfManyProvider implements CallableSignatureOverride, CallableSignatureProvider, MethodReturnTypeProvider
{
    public function __construct(
        private readonly ModelBuilderHelper $builders,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::exact(CanBeOneOfMany::class, 'ofMany')];
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $invocation = $context->invocation;
        $relation = $invocation->receiverType->atomicTypes[0] ?? null;
        $related = $relation instanceof NamedObjectType ? $relation->parameters[0]->atomicTypes[0] ?? null : null;
        if (
            !$related instanceof NamedObjectType
            || !is_a($related->name, Model::class, allow_string: true)
            || !ClosureSignatureHelper::isClosure($invocation, 1, 'aggregate')
        ) {
            return null;
        }

        return ClosureSignatureHelper::create(
            $invocation,
            $context->codebase,
            'aggregate',
            $this->builders->getBuilderType($related, $context->codebase),
        );
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return null;
    }
}
