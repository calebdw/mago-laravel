<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_map;
use function array_pop;
use function count;
use function explode;
use function implode;
use function is_a;
use function str_ends_with;
use function strlen;
use function substr;
use function trait_exists;

final class ModelRelationHelper
{
    public function __construct(
        private readonly RelationResultHelper $results,
        private readonly DynamicRelationHelper $dynamic,
        private readonly PlainRelationHelper $plain,
    ) {}

    public function getProperty(string $class, string $property, Codebase $codebase): ?PropertyType
    {
        // `withCount('posts')` and `withExists('posts')` add these.
        foreach (['_count' => Type::nonNegativeInt(), '_exists' => Type::bool()] as $suffix => $type) {
            if (!str_ends_with($property, $suffix)) {
                continue;
            }

            $relation = substr($property, 0, -strlen($suffix));
            $exists =
                $this->getRelations($class, Str::camel($relation), $codebase) !== []
                || $this->getRelations($class, $relation, $codebase) !== [];

            return $exists ? new PropertyType($type) : null;
        }

        $types = [];
        foreach ($this->getRelations($class, $property, $codebase) as $relation) {
            $types[] = $this->results->getType($relation, $codebase);
        }

        return $types === [] ? null : new PropertyType(TypeParser::union(...$types));
    }

    /** Follows a path such as `posts.comments` to the model it ends at. */
    public function getRelated(NamedObjectType $model, string $path, Codebase $codebase): ?NamedObjectType
    {
        foreach (explode('.', $path) as $name) {
            $relations = $this->getRelations($model->name, $name, $codebase);
            $related = count($relations) === 1 ? $relations[0]->parameters[0]->atomicTypes ?? [] : [];
            if (
                count($related) !== 1
                || !$related[0] instanceof NamedObjectType
                || !is_a($related[0]->name, Model::class, allow_string: true)
            ) {
                return null;
            }

            $model = $related[0];
        }

        return $model;
    }

    /** Follows a path such as `posts.comments` to its last relation. */
    public function getRelation(NamedObjectType $model, string $path, Codebase $codebase): ?Type
    {
        $names = explode('.', $path);
        $name = array_pop($names);
        $parent = $names === [] ? $model : $this->getRelated($model, implode('.', $names), $codebase);
        $relations = $parent === null ? [] : $this->getRelations($parent->name, $name, $codebase);
        if ($parent === null || count($relations) !== 1) {
            return null;
        }

        // Outside of the model `$this` is just the model.
        $parameters = array_map(static function (Type $type) use ($parent): Type {
            $declared = $type->atomicTypes[0];
            $isThis = $declared instanceof NamedObjectType && ($declared->isThis || $declared->static);

            return $isThis ? TypeParser::plainObject($parent->name) : $type;
        }, $relations[0]->parameters ?? []);

        return Type::namedObject($relations[0]->name, ...$parameters);
    }

    /** @return list<NamedObjectType> */
    private function getRelations(string $class, string $method, Codebase $codebase): array
    {
        $declaration = $codebase->getDeclaringMethod($class, $method);
        if ($declaration === null) {
            $relation = $this->dynamic->find($class, $method);

            return $relation === null ? [] : [$relation];
        }

        $relation = $this->plain->find($class, $method, $codebase);
        if ($relation !== null) {
            return [$relation];
        }

        $relations = [];
        foreach ($declaration->returnType?->type->atomicTypes ?? [] as $relation) {
            if (!$relation instanceof NamedObjectType || !is_a($relation->name, Relation::class, allow_string: true)) {
                return [];
            }

            $relations[] = new NamedObjectType(
                $relation->name,
                array_map(static fn(Type $type): Type => self::bind($type, $class), $relation->parameters ?? []),
                $relation->variances,
                $relation->static,
                $relation->isThis,
                $relation->intersections,
                $relation->remappedParameters,
            );
        }

        return $relations;
    }

    /** A relation to `static`, or to `self` within a trait, is one to the model that has it. */
    private static function bind(Type $type, string $class): Type
    {
        $types = [];
        foreach ($type->atomicTypes as $atomicType) {
            $isModel =
                $atomicType instanceof NamedObjectType
                && !$atomicType->isThis
                && ($atomicType->static || trait_exists($atomicType->name));
            $types[] = $isModel ? TypeParser::plainObject($class) : Type::fromAtomic($atomicType);
        }

        return TypeParser::union(...$types);
    }
}
