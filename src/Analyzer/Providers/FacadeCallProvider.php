<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\CallResultHelper;
use CalebDW\MagoLaravel\Support\DelegateHelper;
use Illuminate\Support\Facades\Facade;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\MixedType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

/**
 * Types `DB::transaction(fn () => 1)` and the like, which a facade documents as `mixed`, by the method it calls.
 */
final class FacadeCallProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly DelegateHelper $delegates,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::allMethods(Facade::class)];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $receiver = $invocation->receiverType->atomicTypes[0] ?? null;
        if (!$receiver instanceof NamedObjectType) {
            return null;
        }

        $documented = $context->codebase->getDeclaringMethod($receiver->name, $invocation->name);
        if (!self::isMixed($documented?->returnType?->type)) {
            return null;
        }

        $method = $this->delegates->findMethod($receiver->name, $invocation->name, $context->codebase);
        $returnType = $method?->returnType?->type;
        if ($method === null || $returnType === null) {
            return null;
        }

        $type = CallResultHelper::resolve($returnType, $method, $invocation, $context->types);
        foreach ($type->atomicTypes as $atomicType) {
            if ($atomicType instanceof GenericParameterType) {
                return null;
            }
        }

        return self::isMixed($type) ? null : $type;
    }

    private static function isMixed(?Type $type): bool
    {
        return ($type?->atomicTypes[0] ?? null) instanceof MixedType;
    }
}
