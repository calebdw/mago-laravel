<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_map;
use function is_a;

/**
 * Describes a declared method as it answers a call made somewhere else.
 */
final class MethodHelper
{
    public function __construct(
        private readonly ModelBuilderHelper $builderHelper,
    ) {}

    /** Describes a method the model itself has, whether it is public or not. */
    public function findModelMethod(NamedObjectType $model, string $method, Codebase $codebase): ?BuilderCall
    {
        $metadata = $codebase->getDeclaringMethod(Model::class, $method);

        return $metadata === null ? null : $this->describe($metadata, $model, $codebase);
    }

    public function describe(FunctionLikeMetadata $method, NamedObjectType $receiver, Codebase $codebase): BuilderCall
    {
        return new BuilderCall(
            $this->getSignature($method->originalName, $method->parameters, $receiver, $codebase),
            is_a($receiver->name, Model::class, allow_string: true)
                ? $this->specialize($method->returnType->type ?? Type::mixed(), $receiver, $codebase)
                : $method->returnType->type ?? Type::mixed(),
        );
    }

    /** @param list<ParameterMetadata> $parameters */
    public function getSignature(
        string $method,
        array $parameters,
        NamedObjectType $model,
        Codebase $codebase,
    ): EffectiveCallableSignature {
        return new EffectiveCallableSignature(
            array_map(
                fn(ParameterMetadata $parameter): CallableParameter => new CallableParameter(
                    $parameter->name,
                    $parameter->type === null ? null : $this->specialize($parameter->type->type, $model, $codebase),
                    byReference: $parameter->flags->contains(MetadataFlags::BY_REFERENCE),
                    variadic: $parameter->flags->contains(MetadataFlags::VARIADIC),
                    hasDefault: $parameter->flags->contains(MetadataFlags::HAS_DEFAULT),
                ),
                $parameters,
            ),
            displayName: 'Builder::' . $method,
        );
    }

    public function specialize(Type $type, NamedObjectType $model, Codebase $codebase): Type
    {
        return $this->builderHelper->specialize($type, ['TModel' => Type::fromAtomic($model)], $codebase);
    }
}
