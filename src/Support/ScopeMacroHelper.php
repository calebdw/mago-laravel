<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use ReflectionFunction;
use ReflectionProperty;
use Throwable;

use function array_change_key_case;
use function is_array;
use function strtolower;

/**
 * Finds the methods that the global scopes of a model add to its query, as Scout does with `searchable()`.
 */
final class ScopeMacroHelper
{
    /** @var array<string, array<array-key, mixed>> */
    private array $macros = [];

    public function __construct(
        private readonly ModelHelper $models,
    ) {}

    /** The closure behind the method. Laravel gives it the query before anything else. */
    public function find(string $model, string $method): ?ReflectionFunction
    {
        /** @var mixed $macro */
        $macro = ($this->macros[$model] ??= $this->read($model))[strtolower($method)] ?? null;

        return $macro instanceof Closure ? new ReflectionFunction($macro) : null;
    }

    /** @return array<array-key, mixed> */
    private function read(string $model): array
    {
        try {
            $query = $this->models->getModelInstance($model)?->newQuery();
            /** @var mixed $macros */
            $macros = $query === null ? [] : (new ReflectionProperty(Builder::class, 'localMacros'))->getValue($query);
        } catch (Throwable) {
            return [];
        }

        return is_array($macros) ? array_change_key_case($macros) : [];
    }
}
