<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Analyzer\Types\TypeSubstitutor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use ReflectionClass;

use function array_key_exists;
use function count;
use function is_a;
use function rescue;

/**
 * Finds the builder and collection a model uses.
 */
final class ModelBuilderHelper
{
    /** @var array<string, class-string<Builder<Model>>> */
    private array $builders = [];

    /** @var array<string, class-string<Collection<int, Model>>> */
    private array $collections = [];

    public function __construct(
        private readonly ModelHelper $modelHelper,
        private readonly ExtendsHelper $extends,
    ) {}

    /** @return class-string<Builder<Model>> */
    public function getBuilderClass(string $model): string
    {
        return $this->builders[$model] ??= $this->resolveBuilderClass($model);
    }

    /** @return class-string<Collection<int, Model>> */
    public function getCollectionClass(string $model): string
    {
        return $this->collections[$model] ??= $this->resolveCollectionClass($model);
    }

    /** Finds the model of a builder that names it in `@extends` instead of a template. */
    public function getModelOfBuilder(string $builder): ?string
    {
        $model = $this->extends->getArgument($builder, Builder::class);

        return $model !== null && is_a($model, Model::class, allow_string: true) ? $model : null;
    }

    public function isCustomized(string $model): bool
    {
        return (
            $this->getBuilderClass($model) !== Builder::class
            || $this->getCollectionClass($model) !== Collection::class
        );
    }

    public function getBuilderType(NamedObjectType $model, Codebase $codebase): Type
    {
        $class = $this->getBuilderClass($model->name);

        return ($codebase->getClass($class)->templates ?? []) === []
            ? TypeParser::plainObject($class)
            : Type::namedObject($class, Type::fromAtomic($model));
    }

    public function getCollectionType(NamedObjectType $model, Codebase $codebase, ?Type $key = null): Type
    {
        $class = $this->getCollectionClass($model->name);

        return match (count($codebase->getClass($class)->templates ?? [])) {
            0 => TypeParser::plainObject($class),
            1 => Type::namedObject($class, Type::fromAtomic($model)),
            default => Type::namedObject($class, $key ?? Type::int(), Type::fromAtomic($model)),
        };
    }

    /**
     * Swaps the framework's builders and collections for those of the models they hold.
     *
     * @param array<string, Type> $templates `TModel` also replaces the `static` of a model.
     */
    public function specialize(Type $type, array $templates, Codebase $codebase): Type
    {
        return TypeSubstitutor::map($type, function (AtomicType $atomicType) use ($templates, $codebase): ?Type {
            if ($atomicType instanceof GenericParameterType) {
                return array_key_exists($atomicType->name, $templates) ? $templates[$atomicType->name] : null;
            }

            if (!$atomicType instanceof NamedObjectType) {
                return null;
            }

            if ($atomicType->static && is_a($atomicType->name, Model::class, allow_string: true)) {
                return $templates['TModel'] ?? null;
            }

            return match ($atomicType->name) {
                Builder::class => $this->mapModels(
                    $atomicType->parameters[0] ?? null,
                    fn(NamedObjectType $model): Type => $this->getBuilderType($model, $codebase),
                ),
                Collection::class => $this->mapModels(
                    $atomicType->parameters[1] ?? null,
                    fn(NamedObjectType $model): Type => $this->getCollectionType(
                        $model,
                        $codebase,
                        $atomicType->parameters[0] ?? null,
                    ),
                ),
                default => null,
            };
        });
    }

    /** @param \Closure(NamedObjectType): Type $map */
    private function mapModels(?Type $models, \Closure $map): ?Type
    {
        $types = [];
        foreach ($models->atomicTypes ?? [] as $model) {
            if (!$model instanceof NamedObjectType || !is_a($model->name, Model::class, allow_string: true)) {
                return null;
            }

            $types[] = $map($model);
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    /** @return class-string<Builder<Model>> */
    private function resolveBuilderClass(string $model): string
    {
        $instance = $this->modelHelper->getModelInstance($model);
        if ($instance === null) {
            return Builder::class;
        }

        return rescue(
            static fn(): string => $instance->newEloquentBuilder(
                (new ReflectionClass(QueryBuilder::class))->newInstanceWithoutConstructor(),
            )::class,
            Builder::class,
            report: false,
        );
    }

    /** @return class-string<Collection<int, Model>> */
    private function resolveCollectionClass(string $model): string
    {
        $instance = $this->modelHelper->getModelInstance($model);

        return $instance === null
            ? Collection::class
            : rescue(static fn(): string => $instance->newCollection()::class, Collection::class, report: false);
    }
}
