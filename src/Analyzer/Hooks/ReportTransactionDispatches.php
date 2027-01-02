<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\AfterCommitHelper;
use CalebDW\MagoLaravel\Support\PendingJob;
use CalebDW\MagoLaravel\Support\PendingJobReader;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Syntax\CallExpression;

use function sprintf;

/**
 * Reports jobs dispatched in `DB::transaction()` that do not wait for it to finish.
 */
final class ReportTransactionDispatches implements MethodCallAnalysisHook
{
    public function __construct(
        private readonly AfterCommitHelper $commits,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(DB::class, 'transaction'),
            MethodTarget::exact(ConnectionInterface::class, 'transaction'),
        ];
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::SourceText,
            FileAnalysisRequirement::TargetSubtree,
        ];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $callback = CallExpression::fromNode($context->source, $context->node)->getArgument(0, 'callback');
        foreach ($callback === null ? [] : PendingJobReader::read($callback->value, $context) as $pending) {
            if (!$this->commits->isMissing($pending, $context)) {
                continue;
            }

            $context->report(
                Level::Error,
                Rule::DispatchInTransactionAfterCommit->value,
                $this->createIssue($pending, $context),
            );
        }
    }

    private function createIssue(PendingJob $pending, NodeAnalysisContext $context): Issue
    {
        $issue = Issue::new(sprintf('`%s` can run before this transaction is done.', $pending->class), $pending->span);
        // The pending dispatch asks the job, and not every job has that method.
        if ($context->codebase->getDeclaringMethod($pending->class, 'afterCommit') === null) {
            return $issue->withHelp('Let the job implement `ShouldQueueAfterCommit`, so it waits for that.');
        }

        $issue = $issue->withHelp('Add `->afterCommit()`, so it waits for that.');

        return $pending->afterCommit === null
            ? $issue->withEdit(TextEdit::insert($pending->expression->span->end, '->afterCommit()')->withSafety(
                Safety::PotentiallyUnsafe,
            ))
            : $issue;
    }
}
