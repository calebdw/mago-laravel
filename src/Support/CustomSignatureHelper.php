<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\CallableType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

/**
 * Describes the parameters of a function that takes a closure with one of our types, such as `Closure(builder-of<Post>)`.
 */
final class CustomSignatureHelper
{
    public function __construct(
        private readonly CustomTypeHelper $types,
    ) {}

    /**
     * @param array<string, Type> $templates
     *
     * @return EffectiveCallableSignature|null Null when Mago's own one is as good.
     */
    public function create(
        FunctionLikeMetadata $function,
        string $name,
        ?NamedObjectType $receiver,
        array $templates,
        Codebase $codebase,
    ): ?EffectiveCallableSignature {
        $found = false;
        $parameters = [];
        foreach ($function->parameters as $parameter) {
            $type = $parameter->type?->type;
            $resolved = $type === null ? null : $this->types->resolve($type, $receiver, $templates, $codebase);
            $found = $found || $resolved !== null && $this->hasCallable($resolved);
            $parameters[] = new CallableParameter(
                $parameter->name,
                $resolved ?? $type,
                byReference: $parameter->flags->contains(MetadataFlags::BY_REFERENCE),
                variadic: $parameter->flags->contains(MetadataFlags::VARIADIC),
                hasDefault: $parameter->flags->contains(MetadataFlags::HAS_DEFAULT),
            );
        }

        return $found ? new EffectiveCallableSignature($parameters, displayName: $name) : null;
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
}
