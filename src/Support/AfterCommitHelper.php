<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\Connection;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Throwable;

use function array_filter;
use function in_array;
use function is_array;
use function is_object;
use function is_string;
use function ltrim;
use function method_exists;
use function preg_match;
use function strcasecmp;
use function strtolower;

/**
 * Knows if a job waits until the transaction it is dispatched in is done.
 */
final class AfterCommitHelper
{
    public function __construct(
        private readonly Application $application,
        private readonly MethodTextReader $methods,
    ) {}

    /** Whether it certainly does not wait. */
    public function isMissing(PendingJob $pending, NodeAnalysisContext $context): bool
    {
        $job = $context->codebase->getClass($pending->class);
        if (
            $job === null
            || $job->hasIncompleteHierarchy()
            || $job->flags->contains(MetadataFlags::ABSTRACT)
            || !in_array(strtolower(ShouldQueue::class), $job->parentInterfaces, strict: true)
        ) {
            return false;
        }

        $afterCommit = $pending->afterCommit ?? $context
            ->codebase->getDeclaringProperty($job->name, '$afterCommit')
            ?->defaultType?->type->getLiteralBool();
        if (in_array(strtolower(ShouldQueueAfterCommit::class), $job->parentInterfaces, strict: true)) {
            return $afterCommit === false;
        }

        if ($afterCommit !== null) {
            return !$afterCommit;
        }

        return (
            !$this->decidesItself($job, $context)
            && !$this->isDeferred($pending->connection ?? $this->getConnection($job, $context))
        );
    }

    /** Whether it calls `$this->afterCommit()` or `$this->onConnection()` when it is created. */
    private function decidesItself(ClassLikeMetadata $job, NodeAnalysisContext $context): bool
    {
        foreach ([$job->name, ...$job->parentClasses] as $class) {
            $constructor = $context->codebase->getDeclaringMethod($class, '__construct');
            if (
                $constructor !== null
                && preg_match('/afterCommit|connection/i', $this->methods->read($constructor, $context)) === 1
            ) {
                return true;
            }
        }

        return false;
    }

    private function getConnection(ClassLikeMetadata $job, NodeAnalysisContext $context): ?string
    {
        foreach ($context->codebase->getMultipleClassLikes([$job->name, ...$job->parentClasses]) as $class) {
            foreach ($class->attributes ?? [] as $attribute) {
                if (strcasecmp(ltrim($attribute->name, characters: '\\'), Connection::class) === 0) {
                    return $attribute->getArgument(0, 'connection')?->valueType?->getLiteralString() ?? '';
                }
            }
        }

        return $context
            ->codebase->getDeclaringProperty($job->name, '$connection')
            ?->defaultType?->type->getLiteralString();
    }

    private function isDeferred(?string $connection): bool
    {
        try {
            $connections = $this->getConnections();
            /** @var mixed $name */
            $name = $connection ?? $this->application->config('queue.default');
            $settings = is_string($name) ? $connections[$name] ?? null : null;
            if ($settings === null || $this->hasRoutes()) {
                return true;
            }

            // A developer may well use another one than production does.
            $candidates = $connection === null && ($settings['driver'] ?? null) === 'sync' ? $connections : [$settings];
            foreach ($candidates as $candidate) {
                if (($candidate['after_commit'] ?? false) === true) {
                    return true;
                }
            }

            // With a database, the job is a row in the same transaction.
            return in_array($settings['driver'] ?? null, ['database', 'deferred', 'null'], strict: true);
        } catch (Throwable) {
            return true;
        }
    }

    /** @return array<array<array-key, mixed>> */
    private function getConnections(): array
    {
        /** @var mixed $connections */
        $connections = $this->application->config('queue.connections');

        return is_array($connections) ? array_filter($connections, is_array(...)) : [];
    }

    /** `Queue::route()` picks a connection by class, parent or interface. */
    private function hasRoutes(): bool
    {
        $application = $this->application->boot();
        /** @var mixed $routes */
        $routes = $application->bound('queue.routes') ? $application->make('queue.routes') : null;

        return is_object($routes) && method_exists($routes, 'all') && $routes->all() !== [];
    }
}
