<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\Application;
use CalebDW\MagoLaravel\Support\CallReceiverHelper;
use CalebDW\MagoLaravel\Support\LiteralHelper;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Broadcasting\Factory as BroadcastFactory;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;

use function in_array;
use function is_a;
use function is_array;
use function preg_replace;
use function sprintf;
use function strtolower;

/**
 * Reports disks, stores, connections and the like that are not in your config.
 */
final class ReportUndefinedConfigNames implements MethodCallAnalysisHook
{
    private const LOOKUPS = [
        ['filesystems.disks', 'disk', ['disk', 'drive'], [Storage::class, FilesystemFactory::class]],
        ['cache.stores', 'cache store', ['store', 'driver'], [Cache::class, CacheFactory::class]],
        [
            'database.connections',
            'database connection',
            ['connection'],
            [
                DB::class,
                ConnectionResolverInterface::class,
            ],
        ],
        ['queue.connections', 'queue connection', ['connection'], [Queue::class, QueueFactory::class]],
        ['mail.mailers', 'mailer', ['mailer'], [Mail::class, MailFactory::class]],
        ['logging.channels', 'log channel', ['channel', 'driver'], [Log::class, LogManager::class]],
        [
            'broadcasting.connections',
            'broadcast connection',
            ['connection'],
            [
                Broadcast::class,
                BroadcastFactory::class,
            ],
        ],
        ['auth.guards', 'guard', ['guard'], [Auth::class, AuthFactory::class]],
    ];

    public function __construct(
        private readonly CallReceiverHelper $receivers,
        private readonly Application $application,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach (self::LOOKUPS as [$_key, $_label, $methods, $classes]) {
            foreach ($classes as $class) {
                foreach ($methods as $method) {
                    $targets[] = MethodTarget::exact($class, $method);
                }
            }
        }

        return $targets;
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::ReceiverType,
            FileAnalysisRequirement::ArgumentTypes,
            FileAnalysisRequirement::SourceText,
            FileAnalysisRequirement::TargetSubtree,
        ];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        $argument = $call->arguments[0] ?? null;
        $lookup = $this->findLookup($call, $context);
        if ($argument === null || $lookup === null) {
            return;
        }

        [$key, $label] = $lookup;
        foreach (LiteralHelper::getStrings($context->argumentTypes[0] ?? null) as $name) {
            // `mysql::read` is a side of the `mysql` connection.
            $name = (string) preg_replace('/::(?:read|write|direct)$/', replacement: '', subject: $name);
            if ($this->isConfigured($key, $name)) {
                continue;
            }

            $context->report(
                Level::Error,
                Rule::UndefinedConfigName->value,
                Issue::new(sprintf('There is no %s `%s` in `%s`.', $label, $name, $key), $argument->value->span),
            );
        }
    }

    private function isConfigured(string $key, string $name): bool
    {
        return !is_array($this->application->config($key)) || $this->application->config($key . '.' . $name) !== null;
    }

    /** @return array{string, string}|null The config key, and what to call it. */
    private function findLookup(CallExpression $call, NodeAnalysisContext $context): ?array
    {
        $method = strtolower((string) $call->getName($context->source));
        foreach ($this->receivers->get($call, $context) as $receiver) {
            foreach (self::LOOKUPS as [$key, $label, $methods, $classes]) {
                foreach ($classes as $class) {
                    if (
                        in_array($method, $methods, strict: true) && is_a($receiver->name, $class, allow_string: true)
                    ) {
                        return [$key, $label];
                    }
                }
            }
        }

        return null;
    }
}
