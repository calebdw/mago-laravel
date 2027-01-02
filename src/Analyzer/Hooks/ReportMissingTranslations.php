<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Support\MissingTranslationHelper;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\NodeAnalysisHook;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\NodeKind;

use function in_array;
use function ltrim;
use function strtolower;

/**
 * Reports `__('messages.welcom')` when none of your languages have it.
 */
final class ReportMissingTranslations implements NodeAnalysisHook
{
    public function __construct(
        private readonly MissingTranslationHelper $translations,
    ) {}

    public function getTargets(): array
    {
        return [NodeKind::FunctionCall];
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
        $function = strtolower(ltrim((string) $call->getName($context->source), characters: '\\'));
        if (in_array($function, ['__', 'trans', 'trans_choice'], strict: true)) {
            $this->translations->check($call, $context);
        }
    }
}
