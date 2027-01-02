<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\JobHelper;
use CalebDW\MagoLaravel\Support\JobListReader;
use Closure;
use Illuminate\Bus\Batch;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Dispatcher;
use Illuminate\Bus\PendingBatch;
use Illuminate\Contracts\Bus\QueueingDispatcher;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;

use function array_intersect;
use function in_array;
use function sprintf;
use function strtolower;

/**
 * Reports jobs that should not be in `Bus::batch([...])` or `Queue::bulk([...])`.
 */
final class ReportBatchedJobs implements MethodCallAnalysisHook
{
    /** @param list<Rule> $rules */
    public function __construct(
        private readonly array $rules,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(Bus::class, 'batch'),
            MethodTarget::exact(QueueingDispatcher::class, 'batch'),
            MethodTarget::exact(PendingBatch::class, 'add'),
            MethodTarget::exact(Batch::class, 'add'),
            MethodTarget::exact(Bus::class, 'bulk'),
            MethodTarget::exact(Dispatcher::class, 'bulk'),
            MethodTarget::exact(Queue::class, 'bulk'),
            MethodTarget::exact(QueueContract::class, 'bulk'),
        ];
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::ArgumentTypes,
            FileAnalysisRequirement::SourceText,
            FileAnalysisRequirement::TargetSubtree,
        ];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        $argument = $call->getArgument(0, 'jobs');
        if ($argument === null || $argument->unpacked) {
            return;
        }

        $isBulk = strtolower((string) $call->getName($context->source)) === 'bulk';
        foreach (JobListReader::read($argument, $context) as [$class, $span]) {
            $job = $context->codebase->getClassLike($class);
            if ($job === null || $job->hasIncompleteHierarchy()) {
                continue;
            }

            if (
                $this->isOn(Rule::BatchedUniqueJob)
                && in_array(strtolower(ShouldBeUnique::class), $job->parentInterfaces, strict: true)
            ) {
                $context->report(
                    Level::Error,
                    Rule::BatchedUniqueJob->value,
                    Issue::new(
                        sprintf($isBulk ? '`%s` is not unique in bulk.' : '`%s` is not unique in a batch.', $class),
                        $span,
                    )->withHelp('Laravel only looks for another one when you dispatch it by itself.'),
                );
            }

            if (!$isBulk && $this->isOn(Rule::BatchedJobIsBatchable) && $this->isRefused($job, $context->codebase)) {
                $context->report(
                    Level::Error,
                    Rule::BatchedJobIsBatchable->value,
                    Issue::new(sprintf('`%s` cannot be in a batch.', $class), $span)->withHelp(
                        'Use the `Batchable` trait in that job.',
                    ),
                );
            }
        }
    }

    /** Whether no child of the class can be in a batch either, as it may be one of those. */
    private function isRefused(ClassLikeMetadata $job, Codebase $codebase): bool
    {
        if (
            $codebase->getClass($job->name) === null
            || $job->flags->contains(MetadataFlags::ABSTRACT)
            || array_intersect([$job->name, ...$job->parentClasses], [
                strtolower(Closure::class),
                strtolower(PendingBatch::class),
            ]) !== []
        ) {
            return false;
        }

        foreach ([
            $job,
            ...$codebase->getMultipleClassLikes($codebase->getClassDescendants($job->name)),
        ] as $class) {
            if ($class === null || JobHelper::usesTrait($class, Batchable::class)) {
                return false;
            }
        }

        return true;
    }

    private function isOn(Rule $rule): bool
    {
        return in_array($rule, $this->rules, strict: true);
    }
}
