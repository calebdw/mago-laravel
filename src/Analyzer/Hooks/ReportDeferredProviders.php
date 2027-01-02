<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Mago\Sdk\Analyzer\ClassLikeAnalysisHook;
use Mago\Sdk\Analyzer\ClassLikeTarget;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\NodeKind;

use function sprintf;
use function strcasecmp;

/**
 * Reports deferred service providers without `provides()`, as Laravel never loads those.
 */
final class ReportDeferredProviders implements ClassLikeAnalysisHook
{
    public function getTargets(): array
    {
        return [ClassLikeTarget::descendantsOf(DeferrableProvider::class)];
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
        $provider = $class === null ? null : $context->codebase->getClass($class);
        if (
            $name === null
            || $class === null
            || $provider === null
            || $provider->hasIncompleteHierarchy()
            || $provider->flags->contains(MetadataFlags::ABSTRACT)
            || !$this->isLaravels($class, 'provides', $context->codebase)
            // Its events load it as well.
            || !$this->isLaravels($class, 'when', $context->codebase)
        ) {
            return;
        }

        $context->report(
            Level::Error,
            Rule::DeferredProviderProvides->value,
            Issue::new(
                sprintf('Laravel never loads `%s`, as it does not say what it provides.', $class),
                $name->span,
            )->withHelp('Add a `provides()` method that lists what it binds.'),
        );
    }

    private function isLaravels(string $class, string $method, Codebase $codebase): bool
    {
        return (
            strcasecmp($codebase->getDeclaringMethod($class, $method)?->identifier->class ?? '', ServiceProvider::class)
            === 0
        );
    }
}
