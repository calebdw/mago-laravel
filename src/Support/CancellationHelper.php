<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Bus\Batchable;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\NodeAnalysisContext;

use function array_key_exists;
use function array_shift;
use function preg_match;
use function preg_match_all;
use function strcasecmp;
use function strtolower;

use const PREG_SET_ORDER;

/**
 * Finds out if a job stops when its batch is cancelled, as with `$this->batch()?->cancelled()`.
 */
final class CancellationHelper
{
    private const GUARD = '/->\s*(?:cancell?ed|batching)\s*\(|SkipIfBatchCancelled/i';

    /** Someone else gets the job or its batch, and may well do it. */
    private const HANDED_OVER = '/[(,[]\s*(?:\$this|\$this\s*->\s*batch\s*\(\s*\))\s*[,)\]]/i';

    /** Laravel's own middleware that has nothing to do with batches. */
    private const MIDDLEWARE = '/\bnew\s+(?!(?:RateLimited(?:WithRedis)?|WithoutOverlapping|ThrottlesExceptions(?:WithRedis)?|FailOnException|Release|Skip)\b)/i';

    public function __construct(
        private readonly MethodTextReader $methods,
    ) {}

    /** Whether it certainly goes on, as anything unclear counts as a check. */
    public function isIgnored(ClassLikeMetadata $job, NodeAnalysisContext $context): bool
    {
        $handle = $this->find($job->name, 'handle', $context) ?? $this->find($job->name, '__invoke', $context);
        if ($handle === null) {
            return false;
        }

        $seen = [];
        $queue = [$handle];
        foreach (['middleware', '__construct'] as $name) {
            $method = $this->find($job->name, $name, $context);
            if ($method !== null) {
                $queue[] = $method;
            }
        }

        while (($method = array_shift($queue)) !== null) {
            $class = $method->identifier->class ?? '';
            $key = strtolower($class . '::' . $method->name);
            if (array_key_exists($key, $seen) || strcasecmp($class, Batchable::class) === 0) {
                continue;
            }

            $seen[$key] = true;
            $code = $this->methods->read($method, $context);
            if ($code === '' || $this->mayCheck($code, $method->name)) {
                return false;
            }

            $queue = [...$queue, ...$this->findCalls($code, $job->name, $class, $context)];
        }

        return true;
    }

    private function mayCheck(string $code, string $method): bool
    {
        return (
            preg_match(self::GUARD, $code) === 1
            || preg_match(self::HANDED_OVER, $code) === 1
            || strtolower($method) === 'middleware'
            && preg_match(self::MIDDLEWARE, $code) === 1
        );
    }

    /** @return list<FunctionLikeMetadata> The methods of the job that this code calls. */
    private function findCalls(string $code, string $job, string $class, NodeAnalysisContext $context): array
    {
        $calls = [];
        preg_match_all('/(?:\$this\s*->|\b(self|static|parent)\s*::)\s*(\w+)\s*\(/i', $code, $calls, PREG_SET_ORDER);

        $methods = [];
        foreach ($calls as [$_, $keyword, $name]) {
            $receiver = strtolower($keyword) === 'parent'
                ? $context->codebase->getClassLike($class)->directParentClass ?? null
                : $job;
            $method = $receiver === null ? null : $this->find($receiver, $name, $context);
            if ($method !== null) {
                $methods[] = $method;
            }
        }

        return $methods;
    }

    private function find(string $class, string $method, NodeAnalysisContext $context): ?FunctionLikeMetadata
    {
        return $context->codebase->getDeclaringMethod($class, $method);
    }
}
