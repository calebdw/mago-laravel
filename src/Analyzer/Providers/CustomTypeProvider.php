<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\CustomTypeHelper;
use CalebDW\MagoLaravel\Support\DeclaredReturnType;
use CalebDW\MagoLaravel\Support\MethodHelper;
use Mago\Sdk\Analyzer\CallableSignatureOverride;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\CallableType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_map;

/**
 * Types the project's own methods that have `builder-of<Post>` and the like in their PHPDoc.
 */
final class CustomTypeProvider implements CallableSignatureOverride, CallableSignatureProvider, MethodReturnTypeProvider
{
    /** @param non-empty-list<array{class-string, non-empty-string}> $targets */
    public function __construct(
        private readonly array $targets,
        private readonly CustomTypeHelper $types,
        private readonly DeclaredReturnType $declaredReturnType,
        private readonly MethodHelper $methods,
    ) {}

    public function getTargets(): array
    {
        return array_map(static fn(array $target): MethodTarget => MethodTarget::exact(
            $target[0],
            $target[1],
        ), $this->targets);
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $invocation = $context->invocation;
        $method = $this->getMethod($invocation, $context->codebase);
        if ($method === null) {
            return null;
        }

        $receiver = $this->getReceiver($invocation);
        $templates = $receiver === null ? [] : $this->methods->getTemplates($receiver, $context->codebase);
        $found = false;
        $parameters = [];
        foreach ($method->parameters as $parameter) {
            $type = $parameter->type?->type;
            $resolved = $type === null ? null : $this->types->resolve($type, $receiver, $templates, $context->codebase);
            $found = $found || $resolved !== null && $this->hasCallable($resolved);
            $parameters[] = new CallableParameter(
                $parameter->name,
                $resolved ?? $type,
                byReference: $parameter->flags->contains(MetadataFlags::BY_REFERENCE),
                variadic: $parameter->flags->contains(MetadataFlags::VARIADIC),
                hasDefault: $parameter->flags->contains(MetadataFlags::HAS_DEFAULT),
            );
        }

        return $found
            ? new EffectiveCallableSignature(
                $parameters,
                displayName: ($invocation->declaringClass ?? '') . '::' . $method->originalName,
            )
            : null;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $method = $this->getMethod($context->invocation, $context->codebase);
        $declared = $method?->returnType?->type;
        if ($method === null || $declared === null) {
            return null;
        }

        $receiver = $this->getReceiver($context->invocation);
        $type = $this->declaredReturnType->selectBranch($declared, $method, $context);

        $templates = $receiver === null ? [] : $this->methods->getTemplates($receiver, $context->codebase);

        return $type === null ? null : $this->types->resolve($type, $receiver, $templates, $context->codebase);
    }

    /** Anything else is accepted as it is. */
    private function hasCallable(Type $type): bool
    {
        foreach ($type->atomicTypes as $atomicType) {
            if ($atomicType instanceof CallableType) {
                return true;
            }
        }

        return false;
    }

    private function getMethod(Invocation $invocation, Codebase $codebase): ?FunctionLikeMetadata
    {
        $class = $this->getReceiver($invocation)->name ?? $invocation->declaringClass;

        return $class === null ? null : $codebase->getDeclaringMethod($class, $invocation->name);
    }

    private function getReceiver(Invocation $invocation): ?NamedObjectType
    {
        $receiver = $invocation->receiverType->atomicTypes[0] ?? null;

        return $receiver instanceof NamedObjectType ? $receiver : null;
    }
}
