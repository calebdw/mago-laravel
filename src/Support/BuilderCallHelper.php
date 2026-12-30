<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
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
use Mago\Sdk\Analyzer\Type\Visibility;

use function array_map;
use function array_slice;
use function class_uses_recursive;
use function in_array;
use function is_a;
use function preg_match;
use function strcasecmp;
use function ucfirst;

/**
 * Describes the calls an Eloquent builder answers without declaring them.
 */
final class BuilderCallHelper
{
    private const SOFT_DELETES = [
        'withtrashed',
        'onlytrashed',
        'withouttrashed',
        'restore',
        'restoreorcreate',
        'createorrestore',
    ];

    public function __construct(
        private readonly ModelBuilderHelper $builderHelper,
    ) {}

    /** @param string $method In lowercase, as Mago reports every method name. */
    public function find(AtomicType $receiver, string $method, Codebase $codebase): ?BuilderCall
    {
        if (!$receiver instanceof NamedObjectType) {
            return null;
        }

        $model = $this->getModel($receiver, $codebase);
        if ($model === null) {
            return null;
        }

        $forwarder = is_a($receiver->name, Model::class, allow_string: true)
            ? $this->builderHelper->getBuilderType($model, $codebase)
            : Type::fromAtomic($receiver);

        return (
            $this->findScope($model, $method, $forwarder, $codebase)
            ?? $this->findBuilderMethod($receiver, $model, $method, $forwarder, $codebase)
            ?? $this->findSoftDeletes($model, $method, $forwarder, $codebase)
            ?? $this->findDynamicWhere($method, $forwarder)
        );
    }

    /** Gets the model a model, builder or relation queries. */
    public function getModel(NamedObjectType $receiver, Codebase $codebase): ?NamedObjectType
    {
        if (is_a($receiver->name, Model::class, allow_string: true)) {
            return $receiver;
        }

        if (
            !is_a($receiver->name, Builder::class, allow_string: true)
            && !is_a($receiver->name, Relation::class, allow_string: true)
        ) {
            return null;
        }

        if (($receiver->parameters ?? []) === [] && is_a($receiver->name, Builder::class, allow_string: true)) {
            $model = $this->builderHelper->getModelOfBuilder($receiver->name);

            return $model === null ? null : new NamedObjectType($model, null, null, false, false, null, false);
        }

        $model = $receiver->parameters[0]->atomicTypes[0] ?? null;
        if ($model instanceof GenericParameterType) {
            $model = $model->constraint->atomicTypes[0];
        }

        return $model instanceof NamedObjectType && is_a($model->name, Model::class, allow_string: true)
            ? $model
            : null;
    }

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
            $method->returnType->type ?? Type::mixed(),
        );
    }

    public function findScope(NamedObjectType $model, string $method, Type $forwarder, Codebase $codebase): ?BuilderCall
    {
        $scope = $codebase->getDeclaringMethod($model->name, 'scope' . ucfirst($method));
        if ($scope === null) {
            $scope = $codebase->getDeclaringMethod($model->name, $method);
            if ($scope === null || !$this->hasScopeAttribute($scope)) {
                return null;
            }
        }

        return new BuilderCall(
            $this->getSignature($method, array_slice($scope->parameters, offset: 1), $model, $codebase),
            $forwarder,
        );
    }

    private function hasScopeAttribute(FunctionLikeMetadata $method): bool
    {
        if ($method->visibility === Visibility::Public) {
            return false;
        }

        foreach ($method->attributes as $attribute) {
            if (strcasecmp($attribute->name, Scope::class) === 0) {
                return true;
            }
        }

        return false;
    }

    private function findBuilderMethod(
        NamedObjectType $receiver,
        NamedObjectType $model,
        string $method,
        Type $forwarder,
        Codebase $codebase,
    ): ?BuilderCall {
        $builder = $this->builderHelper->getBuilderClass($model->name);
        if ($builder === Builder::class || is_a($receiver->name, Builder::class, allow_string: true)) {
            return null;
        }

        $metadata = $codebase->getDeclaringMethod($builder, $method);
        if ($metadata === null || $metadata->visibility !== Visibility::Public) {
            return null;
        }

        $returnType = $metadata->returnType?->type;

        return new BuilderCall(
            $this->getSignature($method, $metadata->parameters, $model, $codebase),
            $returnType === null || $this->returnsItself($returnType, $builder)
                ? $forwarder
                : $this->specialize($returnType, $model, $codebase),
        );
    }

    private function returnsItself(Type $type, string $builder): bool
    {
        foreach ($type->atomicTypes as $atomicType) {
            if (
                $atomicType instanceof NamedObjectType
                && ($atomicType->static || $atomicType->isThis || strcasecmp($atomicType->name, $builder) === 0)
            ) {
                return true;
            }
        }

        return false;
    }

    private function findSoftDeletes(
        NamedObjectType $model,
        string $method,
        Type $forwarder,
        Codebase $codebase,
    ): ?BuilderCall {
        if (
            !in_array($method, self::SOFT_DELETES, strict: true)
            || !in_array(SoftDeletes::class, class_uses_recursive($model->name), strict: true)
        ) {
            return null;
        }

        $parameters = match ($method) {
            'withtrashed' => [new CallableParameter('$withTrashed', Type::bool(), hasDefault: true)],
            'restoreorcreate', 'createorrestore' => [
                new CallableParameter('$attributes', Type::array(Type::string(), Type::mixed()), hasDefault: true),
                new CallableParameter('$values', Type::array(Type::string(), Type::mixed()), hasDefault: true),
            ],
            default => [],
        };

        return new BuilderCall(new EffectiveCallableSignature($parameters, displayName: 'Builder::' . $method), match (
            $method
        ) {
            'restore' => Type::int(),
            'restoreorcreate', 'createorrestore' => Type::fromAtomic($model),
            default => $forwarder,
        });
    }

    private function findDynamicWhere(string $method, Type $forwarder): ?BuilderCall
    {
        if (preg_match('/^where./', $method) !== 1) {
            return null;
        }

        return new BuilderCall(new EffectiveCallableSignature([
            new CallableParameter('$value', Type::mixed()),
            new CallableParameter('$values', Type::mixed(), variadic: true),
        ], displayName: 'Builder::' . $method), $forwarder);
    }

    /** @param list<ParameterMetadata> $parameters */
    private function getSignature(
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

    private function specialize(Type $type, NamedObjectType $model, Codebase $codebase): Type
    {
        return $this->builderHelper->specialize($type, ['TModel' => Type::fromAtomic($model)], $codebase);
    }
}
