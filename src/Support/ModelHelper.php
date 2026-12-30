<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Model;
use ReflectionClass;

use function array_key_exists;
use function class_exists;
use function is_a;
use function rescue;
use function strtolower;

final class ModelHelper
{
    /** @var array<string, Model|null> */
    private array $instances = [];

    public function __construct(
        private readonly Application $application,
    ) {}

    public function getModelInstance(string $class): ?Model
    {
        $key = strtolower($class);

        return array_key_exists($key, $this->instances)
            ? $this->instances[$key]
            : ($this->instances[$key] = $this->createInstance($class));
    }

    private function createInstance(string $class): ?Model
    {
        $this->application->boot();

        if (!rescue(static fn() => class_exists($class), false, report: false) || !is_a($class, Model::class, true)) {
            return null;
        }

        $reflection = new ReflectionClass($class);
        if ($reflection->isAbstract()) {
            return null;
        }

        return rescue(
            static fn() => $reflection->newInstance(),
            static fn() => rescue(static fn() => $reflection->newInstanceWithoutConstructor(), report: false),
            report: false,
        );
    }
}
