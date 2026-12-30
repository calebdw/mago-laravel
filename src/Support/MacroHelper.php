<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Carbon\CarbonInterface;
use Carbon\FactoryImmutable;
use Closure;
use Illuminate\Auth\RequestGuard;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Facade;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionProperty;
use Throwable;

use function array_change_key_case;
use function array_key_exists;
use function class_exists;
use function explode;
use function function_exists;
use function interface_exists;
use function is_a;
use function is_array;
use function is_object;
use function is_string;
use function method_exists;
use function property_exists;
use function str_contains;
use function str_starts_with;

/**
 * Finds the macros and mixins the booted application has registered.
 */
final class MacroHelper
{
    /** @var array<string, list<class-string>> */
    private array $sources = [];

    /** @var array<string, array<array-key, mixed>> */
    private array $macros = [];

    public function __construct(
        private readonly Application $application,
        private readonly ModelBuilderHelper $builderHelper,
        private readonly bool $forwardModelCalls,
    ) {}

    /** @param string $method In lowercase, as Mago reports every method name. */
    public function find(string $class, string $method): ?Macro
    {
        foreach ($this->getSources($class) as $source) {
            if (!array_key_exists($source, $this->macros)) {
                $this->macros[$source] = $this->read($source);
            }

            if (!array_key_exists($method, $this->macros[$source])) {
                continue;
            }

            $function = $this->reflect($this->macros[$source][$method]);

            return $function === null
                ? null
                : new Macro(
                    $source,
                    $function,
                    forwarded: $source === QueryBuilder::class
                    && !is_a($class, QueryBuilder::class, allow_string: true),
                );
        }

        return null;
    }

    /** @return list<class-string> The classes whose macros a call on this one can reach. */
    public function getSources(string $class): array
    {
        return $this->sources[$class] ??= $this->findSources($class);
    }

    /** @param class-string $class */
    public function isMacroable(string $class): bool
    {
        return (
            property_exists($class, 'macros')
            && ($this->hasMethod($class, 'hasMacro') || $this->hasMethod($class, 'hasGlobalMacro'))
        );
    }

    private function hasMethod(string $class, string $method): bool
    {
        return method_exists($class, $method);
    }

    /** @return list<class-string> */
    private function findSources(string $class): array
    {
        if (is_a($class, Facade::class, allow_string: true)) {
            return $this->findFacadeSources($class);
        }

        // Every Carbon class has the same macros.
        if (is_a($class, CarbonInterface::class, allow_string: true)) {
            return [CarbonInterface::class];
        }

        if (interface_exists($class)) {
            return str_starts_with($class, 'Illuminate\\Contracts\\') ? $this->resolve($class) : [];
        }

        if (!class_exists($class)) {
            return [];
        }

        if (is_a($class, Model::class, allow_string: true)) {
            return (
                $this->forwardModelCalls
                    ? [$this->builderHelper->getBuilderClass($class), Builder::class, QueryBuilder::class]
                    : []
            );
        }

        return (
            is_a($class, Relation::class, allow_string: true) || is_a($class, Builder::class, allow_string: true)
                ? [$class, Builder::class, QueryBuilder::class]
                : [$class]
        );
    }

    /**
     * @param class-string<Facade> $facade
     *
     * @return list<class-string>
     */
    private function findFacadeSources(string $facade): array
    {
        try {
            /** @var mixed $root */
            $root = $facade::getFacadeRoot();
        } catch (Throwable) {
            return [];
        }

        if (!is_object($root)) {
            return [];
        }

        return match (true) {
            $root instanceof AuthFactory => [$root::class, SessionGuard::class, RequestGuard::class],
            $root instanceof CacheFactory => [$root::class, CacheRepository::class],
            default => [$root::class],
        };
    }

    /** @return list<class-string> */
    private function resolve(string $contract): array
    {
        try {
            /** @var mixed $concrete */
            $concrete = $this->application->boot()->make($contract);
        } catch (Throwable) {
            return [];
        }

        return is_object($concrete) ? [$concrete::class] : [];
    }

    /**
     * @param class-string $class
     *
     * @return array<array-key, mixed>
     */
    private function read(string $class): array
    {
        if (is_a($class, CarbonInterface::class, allow_string: true)) {
            /** @var mixed $macros */
            $macros = FactoryImmutable::getInstance()->getSettings()['macros'] ?? [];

            return is_array($macros) ? array_change_key_case($macros) : [];
        }

        if (!$this->isMacroable($class)) {
            return [];
        }

        $property = new ReflectionProperty($class, 'macros');
        /** @var mixed $macros */
        $macros = $property->isStatic() ? $property->getValue() : [];

        return is_array($macros) ? array_change_key_case($macros) : [];
    }

    private function reflect(mixed $macro): ?ReflectionFunctionAbstract
    {
        if (is_string($macro) && str_contains($macro, '::')) {
            $macro = explode('::', $macro, limit: 2);
        }

        return match (true) {
            $macro instanceof Closure => new ReflectionFunction($macro),
            is_string($macro) && function_exists($macro) => new ReflectionFunction($macro),
            is_array($macro) => $this->reflectMethod($macro[0] ?? null, $macro[1] ?? null),
            is_object($macro) && method_exists($macro, '__invoke') => new ReflectionMethod($macro, '__invoke'),
            default => null,
        };
    }

    private function reflectMethod(mixed $class, mixed $method): ?ReflectionMethod
    {
        /** @var mixed $name */
        $name = is_object($class) ? $class::class : $class;

        return is_string($name) && class_exists($name) && is_string($method) && method_exists($name, $method)
            ? new ReflectionMethod($name, $method)
            : null;
    }
}
