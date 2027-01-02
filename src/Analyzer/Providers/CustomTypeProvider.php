<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\CallResultHelper;
use CalebDW\MagoLaravel\Support\CustomSignatureHelper;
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
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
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
        private readonly CustomSignatureHelper $signatures,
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

        return $this->signatures->create(
            $method,
            ($invocation->declaringClass ?? '') . '::' . $method->originalName,
            $receiver,
            $templates,
            $context->codebase,
        );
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

        if ($type === null) {
            return null;
        }

        $known = CallResultHelper::resolve($type, $method, $context->invocation, $context->types);

        return $this->types->resolve($known, $receiver, $templates, $context->codebase);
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
