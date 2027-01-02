<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\CallResultHelper;
use CalebDW\MagoLaravel\Support\CustomSignatureHelper;
use CalebDW\MagoLaravel\Support\CustomTypeHelper;
use CalebDW\MagoLaravel\Support\DeclaredReturnType;
use Mago\Sdk\Analyzer\CallableSignatureOverride;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

use function array_map;

/**
 * Types the project's own functions that have `builder-of<Post>` and the like in their PHPDoc.
 */
final class CustomFunctionProvider implements CallableSignatureOverride, FunctionReturnTypeProvider
{
    /** @param non-empty-list<non-empty-string> $targets */
    public function __construct(
        private readonly array $targets,
        private readonly CustomTypeHelper $types,
        private readonly CustomSignatureHelper $signatures,
        private readonly DeclaredReturnType $declaredReturnType,
    ) {}

    public function getTargets(): array
    {
        return array_map(FunctionTarget::exact(...), $this->targets);
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $function = $context->codebase->getFunction($context->invocation->name);

        return (
            $function === null
                ? null
                : $this->signatures->create($function, $function->originalName, null, [], $context->codebase)
        );
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $function = $context->codebase->getFunction($context->invocation->name);
        $declared = $function?->returnType?->type;
        $type =
            $function === null || $declared === null
                ? null
                : $this->declaredReturnType->selectBranch($declared, $function, $context);

        if ($function === null || $type === null) {
            return null;
        }

        $known = CallResultHelper::resolve($type, $function, $context->invocation, $context->types);

        return $this->types->resolve($known, null, [], $context->codebase);
    }
}
