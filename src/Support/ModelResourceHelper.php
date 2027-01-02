<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Attributes\UseResource;
use Illuminate\Database\Eloquent\Attributes\UseResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use ReflectionClass;
use Throwable;

use function array_values;
use function class_exists;
use function class_parents;
use function is_a;
use function is_string;

/**
 * Finds the API resource of a model where Laravel looks for it: an attribute, or a class named after the model.
 */
final class ModelResourceHelper
{
    public function __construct(
        private readonly ModelHelper $models,
    ) {}

    public function getResource(string $model): ?string
    {
        return (
            $this->getAttribute($model, UseResource::class)
            ?? $this->findGuess($model, suffix: '')
            ?? $this->findInParents($model, UseResource::class)
        );
    }

    /** Null when the model has no collection of its own, and its resource has to do. */
    public function getCollection(string $model): ?string
    {
        $own = $this->getAttribute($model, UseResourceCollection::class);
        if ($own !== null || $this->getAttribute($model, UseResource::class) !== null) {
            return $own;
        }

        return (
            $this->findGuess($model, suffix: 'Collection')
            ?? (
                $this->findGuess($model, suffix: '') === null
                    ? $this->findInParents($model, UseResourceCollection::class)
                    : null
            )
        );
    }

    private function findGuess(string $model, string $suffix): ?string
    {
        try {
            /** @var array<mixed> $guesses */
            $guesses = $this->models->getModelInstance($model)?->guessResourceName() ?? [];
        } catch (Throwable) {
            return null;
        }

        /** @var mixed $guess */
        foreach ($guesses as $guess) {
            if (is_string($guess) && is_a($guess . $suffix, JsonResource::class, allow_string: true)) {
                return $guess . $suffix;
            }
        }

        return null;
    }

    /** @param class-string $attribute */
    private function findInParents(string $model, string $attribute): ?string
    {
        $parents = class_exists($model) ? class_parents($model) : false;
        foreach ($parents === false ? [] : array_values($parents) as $parent) {
            $found = $this->getAttribute($parent, $attribute);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /** @param class-string $attribute */
    private function getAttribute(string $class, string $attribute): ?string
    {
        $arguments = class_exists($class)
            ? ((new ReflectionClass($class))->getAttributes($attribute)[0] ?? null)?->getArguments()
            : null;
        /** @var mixed $found */
        $found = $arguments[0] ?? $arguments['class'] ?? null;

        return is_string($found) && is_a($found, JsonResource::class, allow_string: true) ? $found : null;
    }
}
