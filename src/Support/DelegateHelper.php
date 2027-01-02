<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Faker\Generator;
use Illuminate\Cache\CacheManager;
use Illuminate\Database\DatabaseManager;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Log\LogManager;
use Illuminate\Mail\MailManager;
use Illuminate\Queue\QueueManager;
use Illuminate\Redis\RedisManager;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Manager;
use Illuminate\Support\MultipleInstanceManager;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Type\Visibility;
use Throwable;

use function array_key_exists;
use function array_shift;
use function class_exists;
use function function_exists;
use function in_array;
use function interface_exists;
use function is_a;
use function is_object;
use function str_ends_with;
use function str_starts_with;

/**
 * Finds the objects that answer the calls a class does not answer itself.
 */
final class DelegateHelper
{
    /** @var array<string, list<class-string>> */
    private array $delegates = [];

    public function __construct(
        private readonly Application $application,
    ) {}

    public function findMethod(string $class, string $method, Codebase $codebase): ?FunctionLikeMetadata
    {
        foreach ($this->getDelegates($class) as $delegate) {
            $metadata = $codebase->getDeclaringMethod($delegate, $method);
            if ($metadata !== null && $metadata->visibility === Visibility::Public) {
                return $metadata;
            }
        }

        return null;
    }

    /** @return list<class-string> Including the delegates of a delegate, as a contract may be bound to a manager. */
    private function getDelegates(string $class): array
    {
        if (array_key_exists($class, $this->delegates)) {
            return $this->delegates[$class];
        }

        $found = [];
        $pending = [$class];
        while ($pending !== []) {
            foreach ($this->findDelegates(array_shift($pending)) as $delegate) {
                if ($delegate === $class || in_array($delegate, $found, strict: true)) {
                    continue;
                }

                $found[] = $delegate;
                $pending[] = $delegate;
            }
        }

        return $this->delegates[$class] = $found;
    }

    /** @return list<class-string> */
    private function findDelegates(string $class): array
    {
        try {
            /** @var list<mixed> $delegates */
            $delegates = match (true) {
                interface_exists($class) => str_starts_with($class, 'Illuminate\\Contracts\\')
                    ? [$this->application->boot()->make($class)]
                    : [],
                !class_exists($class) => [],
                is_a($class, Facade::class, allow_string: true) => [$class::getFacadeRoot()],
                is_a($class, Manager::class, allow_string: true) => [
                    $this->application->boot()->make($class)->driver(),
                ],
                is_a($class, MultipleInstanceManager::class, allow_string: true) => [
                    $this->application->boot()->make($class)->instance(),
                ],
                is_a($class, Generator::class, allow_string: true) => $this->getFaker()->getProviders(),
                default => $this->getDefaults($class),
            };
        } catch (Throwable) {
            return [];
        }

        $classes = [];
        /** @var mixed $delegate */
        foreach ($delegates as $delegate) {
            if (!is_object($delegate)) {
                continue;
            }

            $classes[] = $delegate::class;
        }

        return $classes;
    }

    /**
     * What the managers that do not extend `Manager` call by default.
     *
     * @param class-string $class
     *
     * @return list<mixed>
     */
    private function getDefaults(string $class): array
    {
        if (!str_starts_with($class, 'Illuminate\\') || !str_ends_with($class, 'Manager')) {
            return [];
        }

        $manager = $this->application->boot()->make($class);

        return match (true) {
            $manager instanceof CacheManager => [$manager->store()],
            $manager instanceof DatabaseManager => [$manager->connection()],
            $manager instanceof FilesystemManager => [$manager->disk()],
            $manager instanceof LogManager => [$manager->driver()],
            $manager instanceof MailManager => [$manager->mailer()],
            $manager instanceof QueueManager => [$manager->connection()],
            $manager instanceof RedisManager => [$manager->connection()],
            default => [],
        };
    }

    private function getFaker(): Generator
    {
        $this->application->boot();

        return function_exists('fake') ? fake() : $this->application->boot()->make(Generator::class);
    }
}
