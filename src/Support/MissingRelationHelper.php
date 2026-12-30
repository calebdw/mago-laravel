<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use ReflectionClass;

use function explode;
use function in_array;
use function is_a;
use function method_exists;

/**
 * Tells which relation is not there. Anything uncertain is taken to exist.
 */
final class MissingRelationHelper
{
    public function __construct(
        private readonly ModelRelationHelper $relations,
        private readonly ModelHelper $models,
    ) {}

    /** Finds the first part of a path such as `posts.comments` that is certainly not a relation. */
    public function find(NamedObjectType $model, string $path, Codebase $codebase): ?MissingRelation
    {
        foreach (explode('.', $path) as $name) {
            if ($this->isMissing($model->name, $name, $codebase)) {
                return new MissingRelation($model->name, $name);
            }

            $model = $this->relations->getRelated($model, $name, $codebase);
            if ($model === null) {
                return null;
            }
        }

        return null;
    }

    private function isMissing(string $class, string $name, Codebase $codebase): bool
    {
        if (!is_a($class, Model::class, allow_string: true)) {
            return false;
        }

        // Only a model that can be made says which relations it has.
        $model = $this->models->getModelInstance($class);
        if ($model === null || $model->relationResolver($class, $name) !== null) {
            return false;
        }

        $method = $codebase->getDeclaringMethod($class, $name);
        if ($method === null) {
            return !method_exists($class, $name);
        }

        foreach ($method->returnType?->type->atomicTypes ?? [] as $type) {
            $isOther =
                $type instanceof ScalarType
                || $type instanceof NamedObjectType
                && !is_a($type->name, Relation::class, allow_string: true)
                && !in_array($type->name, (new ReflectionClass(Relation::class))->getInterfaceNames(), strict: true);
            if (!$isOther) {
                return false;
            }
        }

        return $method->returnType !== null;
    }
}
