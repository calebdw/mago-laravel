<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\BuilderCall;
use CalebDW\MagoLaravel\Support\CallResultHelper;
use CalebDW\MagoLaravel\Support\CollectionProxyHelper;
use CalebDW\MagoLaravel\Support\MethodHelper;
use Illuminate\Support\HigherOrderCollectionProxy;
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
use Mago\Sdk\Analyzer\Type\EnumType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\Visibility;
use Mago\Sdk\Analyzer\TypeComparator;

use function array_map;

/**
 * Types `$users->each->delete()`.
 */
final class CollectionProxyCallProvider implements CallableSignatureProvider, MethodReturnTypeProvider
{
    public function __construct(
        private readonly CollectionProxyHelper $proxies,
        private readonly MethodHelper $methods,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::allMethods(HigherOrderCollectionProxy::class)];
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        return $this->find($context->invocation, $context->codebase, $context->types)?->signature;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $receiver = $context->invocation->receiverType;
        $proxy = $receiver === null ? null : $this->proxies->getProxy($receiver);
        $call = $this->find($context->invocation, $context->codebase, $context->types);

        return $proxy === null || $call === null ? null : $this->proxies->getResult($proxy, $call->returnType);
    }

    private function find(Invocation $invocation, Codebase $codebase, TypeComparator $comparator): ?BuilderCall
    {
        $proxy = $invocation->receiverType === null ? null : $this->proxies->getProxy($invocation->receiverType);
        if ($proxy === null) {
            return null;
        }

        $unknown = $this->proxies->getUnknownItem($proxy);
        if ($unknown !== null) {
            return new BuilderCall(new EffectiveCallableSignature([
                new CallableParameter('$arguments', Type::mixed(), variadic: true),
            ]), $unknown);
        }

        $calls = [];
        foreach ($proxy->value->atomicTypes as $item) {
            // Mago has its own say on what may be null.
            if ($item instanceof SimpleAtomicType && $item->kind === SimpleAtomicTypeKind::Null) {
                continue;
            }

            if ($item instanceof EnumType) {
                $item = TypeParser::plainObject($item->name)->atomicTypes[0];
            }

            $method = $item instanceof NamedObjectType
                ? $codebase->getDeclaringMethod($item->name, $invocation->name)
                : null;
            if (!$item instanceof NamedObjectType || $method === null || $method->visibility !== Visibility::Public) {
                return null;
            }

            $calls[] = $this->methods->describe(
                $method,
                $item,
                $codebase,
                CallResultHelper::resolve(
                    $method->returnType->type ?? Type::mixed(),
                    $method,
                    $invocation,
                    $comparator,
                ),
            );
        }

        if ($calls === []) {
            return null;
        }

        return new BuilderCall(
            $calls[0]->signature,
            TypeParser::union(...array_map(static fn(BuilderCall $call): Type => $call->returnType, $calls)),
        );
    }
}
