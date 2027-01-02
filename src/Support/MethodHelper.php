<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeSubstitutor;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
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

    /** @param Type|null $returnType When this call is known to give something more precise. */
    public function describe(
        FunctionLikeMetadata $method,
        NamedObjectType $receiver,
        Codebase $codebase,
        ?Type $returnType = null,
    ): BuilderCall {
        $returnType ??= $method->returnType->type ?? Type::mixed();
        $templates = $this->getTemplates($receiver, $codebase);
        $bind = match (true) {
            is_a($receiver->name, Model::class, allow_string: true) => fn(Type $type): Type => $this->specialize(
                $type,
                $receiver,
                $codebase,
            ),
            $templates === [] => static fn(Type $type): Type => $type,
            default => static fn(Type $type): Type => self::bind($type, $receiver, $templates),
        };

        return new BuilderCall(
            $this->createSignature($method->originalName, $method->parameters, $bind),
            $bind($returnType),
        );
    }

    /**
     * A template of the method itself depends on the call, so its constraint is all there is.
     *
     * @param array<string, Type> $templates
     */
    private static function bind(Type $type, NamedObjectType $receiver, array $templates): Type
    {
        return TypeSubstitutor::map($type, static function (AtomicType $atomicType) use ($receiver, $templates): ?Type {
            if ($atomicType instanceof GenericParameterType) {
                return $templates[$atomicType->name] ?? $atomicType->constraint;
            }

            if (!$atomicType instanceof NamedObjectType || !$atomicType->static && !$atomicType->isThis) {
                return null;
            }

            $parameters = $atomicType->parameters ?? [];

            return $parameters === []
                ? Type::fromAtomic($receiver)
                : Type::namedObject($receiver->name, ...$parameters);
        });
    }

    /** @return array<string, Type> What the receiver has for the templates of its class. */
    public function getTemplates(NamedObjectType $receiver, Codebase $codebase): array
    {
        $templates = [];
        $parameters = $receiver->parameters ?? [];
        if ($parameters !== []) {
            foreach ($codebase->getClassLike($receiver->name)->templates ?? [] as $index => $template) {
                $templates[$template->name] = $parameters[$index] ?? $template->constraint;
            }
        }

        return $templates;
    }

    /** @param list<ParameterMetadata> $parameters */
    public function getSignature(
        string $method,
        array $parameters,
        NamedObjectType $model,
        Codebase $codebase,
    ): EffectiveCallableSignature {
        return $this->createSignature($method, $parameters, fn(Type $type): Type => $this->specialize(
            $type,
            $model,
            $codebase,
        ));
    }

    /**
     * @param list<ParameterMetadata> $parameters
     * @param Closure(Type): Type $bind
     */
    private function createSignature(string $method, array $parameters, Closure $bind): EffectiveCallableSignature
    {
        return new EffectiveCallableSignature(
            array_map(
                static fn(ParameterMetadata $parameter): CallableParameter => new CallableParameter(
                    $parameter->name,
                    $parameter->type === null ? null : $bind($parameter->type->type),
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
