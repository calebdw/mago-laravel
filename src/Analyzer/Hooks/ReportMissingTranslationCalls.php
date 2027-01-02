<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Support\MissingTranslationHelper;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Facades\Lang;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Syntax\CallExpression;

/**
 * Reports `Lang::get('messages.welcom')` when none of your languages have it.
 */
final class ReportMissingTranslationCalls implements MethodCallAnalysisHook
{
    public function __construct(
        private readonly MissingTranslationHelper $translations,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([Lang::class, Translator::class] as $class) {
            foreach (['get', 'choice'] as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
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
        $this->translations->check(CallExpression::fromNode($context->source, $context->node), $context);
    }
}
