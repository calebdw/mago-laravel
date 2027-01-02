<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\JobHelper;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Mago\Sdk\Analyzer\ClassLikeAnalysisHook;
use Mago\Sdk\Analyzer\ClassLikeTarget;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\NodeKind;

use function in_array;
use function sprintf;
use function strtolower;

/**
 * Reports queued jobs that miss something they need, such as `uniqueId()` on a unique one.
 */
final class ReportJobDefinitions implements ClassLikeAnalysisHook
{
    /** @param list<Rule> $rules */
    public function __construct(
        private readonly array $rules,
    ) {}

    public function getTargets(): array
    {
        return [ClassLikeTarget::descendantsOf(ShouldQueue::class)];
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
        $name = $context->source->getFirstDescendant($context->node, NodeKind::LocalIdentifier);
        $class = $name === null ? null : $context->source->getResolvedName($name)?->name;
        $job = $class === null ? null : $context->codebase->getClass($class);
        if (
            $name === null
            || $class === null
            || $job === null
            || $job->hasIncompleteHierarchy()
            || $job->flags->contains(MetadataFlags::ABSTRACT)
        ) {
            return;
        }

        if (in_array(strtolower(ShouldBeUnique::class), $job->parentInterfaces, strict: true)) {
            $this->checkUnique($context, $class, $job, $name->span);
        }
    }

    private function checkUnique(NodeAnalysisContext $context, string $class, ClassLikeMetadata $job, Span $span): void
    {
        if ($this->isOn(Rule::UniqueJobUniqueId) && JobHelper::needsUniqueId($job, $context->codebase)) {
            $context->report(
                Level::Error,
                Rule::UniqueJobUniqueId->value,
                Issue::new(
                    sprintf('Only one `%s` can be queued at a time, whatever you give it.', $class),
                    $span,
                )->withHelp('Add a `uniqueId()` method that tells one from the other.'),
            );
        }

        if ($this->isOn(Rule::UniqueJobUniqueFor) && JobHelper::needsUniqueFor($job, $context->codebase)) {
            $context->report(
                Level::Error,
                Rule::UniqueJobUniqueFor->value,
                Issue::new(
                    sprintf('The lock of `%s` has no end, so it can get stuck when a worker dies.', $class),
                    $span,
                )->withHelp('Set `$uniqueFor` to the number of seconds the lock may last.'),
            );
        }
    }

    private function isOn(Rule $rule): bool
    {
        return in_array($rule, $this->rules, strict: true);
    }
}
