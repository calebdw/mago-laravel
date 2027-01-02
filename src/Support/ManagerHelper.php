<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Support\Manager;
use Illuminate\Support\Str;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Throwable;

use function array_key_exists;
use function is_a;
use function is_object;
use function is_string;

/**
 * Finds the driver of a manager, such as the one `createStripeDriver()` makes for `driver('stripe')`.
 */
final class ManagerHelper
{
    /** @var array<string, class-string|null> */
    private array $drivers = [];

    /** @var array<string, string|null> */
    private array $defaults = [];

    public function __construct(
        private readonly Application $application,
    ) {}

    /** @param string|null $driver Null for the default one. */
    public function getDriver(string $manager, ?string $driver, Codebase $codebase): ?Type
    {
        $driver ??= $this->getDefault($manager);
        if ($driver === null || $driver === '') {
            return null;
        }

        $created = $codebase->getDeclaringMethod($manager, 'create' . Str::studly($driver) . 'Driver');
        $type = $created?->returnType?->type;
        foreach ($type->atomicTypes ?? [] as $atomicType) {
            if ($atomicType instanceof NamedObjectType) {
                return $type;
            }
        }

        $class = $this->getMade($manager, $driver);

        return $class === null ? null : TypeParser::plainObject($class);
    }

    private function getDefault(string $manager): ?string
    {
        if (array_key_exists($manager, $this->defaults)) {
            return $this->defaults[$manager];
        }

        try {
            /** @var mixed $default */
            $default = $this->getManager($manager)?->getDefaultDriver();
        } catch (Throwable) {
            $default = null;
        }

        return $this->defaults[$manager] = is_string($default) ? $default : null;
    }

    /** @return class-string|null */
    private function getMade(string $manager, string $driver): ?string
    {
        $key = $manager . '::' . $driver;
        if (array_key_exists($key, $this->drivers)) {
            return $this->drivers[$key];
        }

        try {
            /** @var mixed $made */
            $made = $this->getManager($manager)?->driver($driver);
        } catch (Throwable) {
            $made = null;
        }

        return $this->drivers[$key] = is_object($made) ? $made::class : null;
    }

    private function getManager(string $class): ?Manager
    {
        /** @var mixed $manager */
        $manager = is_a($class, Manager::class, allow_string: true) ? $this->application->boot()->make($class) : null;

        return $manager instanceof Manager ? $manager : null;
    }
}
