<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ClosureSignatureHelper;
use CalebDW\MagoLaravel\Support\ModelPropertyResolver;
use CalebDW\MagoLaravel\Support\ResourceHelper;
use Illuminate\Http\Resources\ConditionallyLoadsAttributes;
use Mago\Sdk\Analyzer\CallableSignatureOverride;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;

use function array_filter;
use function array_map;

/**
 * Gives the closure of `$this->whenLoaded('posts', fn ($posts) => ...)` the relation.
 */
final class ResourceClosureProvider implements
    CallableSignatureOverride,
    CallableSignatureProvider,
    MethodReturnTypeProvider
{
    private const METHODS = [
        'whenloaded' => 'relationship',
        'whenhas' => 'attribute',
        'whencounted' => 'relationship',
        'whenexistsloaded' => 'relationship',
    ];

    public function __construct(
        private readonly ResourceHelper $resources,
        private readonly ModelPropertyResolver $properties,
    ) {}

    public function getTargets(): array
    {
        return array_map(
            static fn(string $method): MethodTarget => MethodTarget::exact(
                ConditionallyLoadsAttributes::class,
                $method,
            ),
            ['whenLoaded', 'whenHas', 'whenCounted', 'whenExistsLoaded'],
        );
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $invocation = $context->invocation;
        $resource = $invocation->receiverType->atomicTypes[0] ?? null;
        $property = ClosureSignatureHelper::getLiteral($invocation, 0, self::METHODS[$invocation->name] ?? '');
        if (
            $property === null
            || !$resource instanceof NamedObjectType
            || !ClosureSignatureHelper::isClosure($invocation, 1, 'value')
        ) {
            return null;
        }

        $argument = match ($invocation->name) {
            'whencounted' => Type::nonNegativeInt(),
            'whenexistsloaded' => Type::bool(),
            'whenhas' => $this->getType($resource->name, $property, $context->codebase),
            // Laravel does not call it when there is nothing there.
            default => self::withoutNull($this->getType($resource->name, $property, $context->codebase)),
        };

        return $argument === null
            ? null
            : ClosureSignatureHelper::create($invocation, $context->codebase, 'value', $argument);
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return null;
    }

    private function getType(string $resource, string $property, Codebase $codebase): ?Type
    {
        $model = $this->resources->getWrapped($resource, $codebase)[0] ?? null;

        return $model === null ? null : $this->properties->getReadType($model, $property, $codebase);
    }

    private static function withoutNull(?Type $type): ?Type
    {
        $types = array_filter(
            $type->atomicTypes ?? [],
            static fn(AtomicType $atomicType): bool => (
                !$atomicType instanceof SimpleAtomicType
                || $atomicType->kind !== SimpleAtomicTypeKind::Null
            ),
        );

        return $types === [] ? null : TypeParser::union(...array_map(Type::fromAtomic(...), $types));
    }
}
