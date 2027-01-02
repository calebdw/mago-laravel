<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Analyzer\Types\TypeSubstitutor;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ReferenceType;

use function array_key_exists;
use function array_pop;
use function explode;
use function is_a;

/**
 * Resolves the types that PHPDocs can have for models, such as `builder-of<Post>`.
 */
final class CustomTypeHelper
{
    public const string PATTERN = '(?:builder|collection|eager-load|factory|relation)-of|model-property|view-string';

    public function __construct(
        private readonly ModelBuilderHelper $builderHelper,
        private readonly FactoryHelper $factories,
        private readonly ModelRelationHelper $relations,
    ) {}

    /**
     * @param array<string, Type> $templates
     *
     * @return Type|null Null when the type has none of them.
     */
    public function resolve(Type $type, ?NamedObjectType $receiver, array $templates, Codebase $codebase): ?Type
    {
        $found = false;
        $resolved = TypeSubstitutor::map($type, function (AtomicType $atomicType) use (
            $receiver,
            $templates,
            $codebase,
            &$found,
        ): ?Type {
            if ($atomicType instanceof GenericParameterType) {
                return $templates[$atomicType->name] ?? null;
            }

            if ($receiver !== null && $atomicType instanceof NamedObjectType && $this->isSelf($atomicType)) {
                return Type::fromAtomic($receiver);
            }

            if (!$atomicType instanceof ReferenceType) {
                return null;
            }

            $custom = $this->resolveReference($atomicType, $codebase);
            $found = $found || $custom !== null;

            return $custom;
        });

        return $found ? $resolved : null;
    }

    private function isSelf(NamedObjectType $type): bool
    {
        return $type->static || $type->isThis;
    }

    private function resolveReference(ReferenceType $type, Codebase $codebase): ?Type
    {
        $parameters = $type->parameters ?? [];
        // Mago takes the name for one of a class in the same namespace.
        $segments = explode('\\', $type->name ?? '');

        return match (array_pop($segments)) {
            'model-property', 'view-string' => Type::string(),
            'eager-load-of' => Type::union(Type::string(), Type::array(TypeParser::arrayKey(), Type::mixed())),
            'builder-of' => $this->getBuilder($parameters, $codebase),
            'collection-of' => $this->getCollection($parameters, $codebase),
            'factory-of' => $this->mapModels(
                $parameters[0] ?? null,
                Factory::class,
                fn(NamedObjectType $model): ?Type => $this->factories->getFactoryType($model, $codebase),
            ),
            'relation-of' => $this->mapPaths($parameters, fn(
                NamedObjectType $model,
                string $path,
            ): ?Type => $this->relations->getRelation($model, $path, $codebase)) ?? Type::namedObject(
                Relation::class,
                $this->getModel($parameters),
                $this->getModel($parameters),
                Type::mixed(),
            ),
            default => null,
        };
    }

    /** @param list<Type> $parameters */
    private function getBuilder(array $parameters, Codebase $codebase): Type
    {
        $related = $this->mapPaths($parameters, fn(
            NamedObjectType $model,
            string $path,
        ): ?Type => $this->getRelatedBuilder($model, $path, $codebase));

        return $related ?? $this->mapModels(
            $parameters[0] ?? null,
            Builder::class,
            fn(NamedObjectType $model): Type => $this->builderHelper->getBuilderType($model, $codebase),
        );
    }

    private function getRelatedBuilder(NamedObjectType $model, string $path, Codebase $codebase): ?Type
    {
        $related = $this->relations->getRelated($model, $path, $codebase);

        return $related === null ? null : $this->builderHelper->getBuilderType($related, $codebase);
    }

    /** @param list<Type> $parameters */
    private function getCollection(array $parameters, Codebase $codebase): Type
    {
        $key = array_key_exists(1, $parameters) ? $parameters[0] : Type::int();
        $models = [];
        foreach ($this->getModel(
            $parameters,
            offset: array_key_exists(1, $parameters) ? 1 : 0,
        )->atomicTypes as $model) {
            $models[] = $this->isModel($model)
                ? $this->builderHelper->getCollectionType($model, $codebase, $key)
                : Type::namedObject(Collection::class, $key, Type::fromAtomic($model));
        }

        return TypeParser::union(...$models);
    }

    /** @param list<Type> $parameters */
    private function getModel(array $parameters, int $offset = 0): Type
    {
        return $parameters[$offset] ?? TypeParser::plainObject(Model::class);
    }

    /**
     * @param class-string $fallback What a template that is not known yet gives, with the template in it.
     * @param Closure(NamedObjectType): ?Type $map
     */
    private function mapModels(?Type $models, string $fallback, Closure $map): Type
    {
        $types = [];
        foreach ($models->atomicTypes ?? [new NamedObjectType(
            Model::class,
            parameters: null,
            variances: null,
            static: false,
            isThis: false,
            intersections: null,
            remappedParameters: false,
        )] as $model) {
            $types[] = ($this->isModel($model) ? $map($model) : null) ?? Type::namedObject(
                $fallback,
                Type::fromAtomic($model),
            );
        }

        return TypeParser::union(...$types);
    }

    /**
     * @param list<Type> $parameters
     * @param Closure(NamedObjectType, string): ?Type $map
     */
    private function mapPaths(array $parameters, Closure $map): ?Type
    {
        $path = ($parameters[1] ?? null)?->getLiteralString();
        $types = [];
        foreach ($parameters[0]->atomicTypes ?? [] as $model) {
            $type = $path !== null && $this->isModel($model) ? $map($model, $path) : null;
            if ($type !== null) {
                $types[] = $type;
            }
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    /** @assert-if-true NamedObjectType $type */
    private function isModel(AtomicType $type): bool
    {
        return $type instanceof NamedObjectType && is_a($type->name, Model::class, allow_string: true);
    }
}
