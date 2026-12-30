<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\CallReceiverHelper;
use CalebDW\MagoLaravel\Support\CommandHelper;
use CalebDW\MagoLaravel\Support\LiteralHelper;
use Illuminate\Console\Command;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;

use function sprintf;
use function strtolower;

/**
 * Reports arguments and options a command does not have.
 */
final class ReportUndefinedCommandInput implements MethodCallAnalysisHook
{
    public function __construct(
        private readonly CallReceiverHelper $receivers,
        private readonly CommandHelper $commands,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::exact(Command::class, 'argument'), MethodTarget::exact(Command::class, 'option')];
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
        $argument = $call->getArgument(0, 'key');
        if ($argument === null) {
            return;
        }

        $kind = strtolower((string) $call->getName($context->source));
        foreach ($this->receivers->get($call, $context) as $command) {
            foreach (LiteralHelper::getStrings($context->argumentTypes[$argument->index] ?? null) as $name) {
                if (!$this->commands->isMissing($command->name, $kind, $name)) {
                    continue;
                }

                $context->report(
                    Level::Error,
                    Rule::UndefinedCommandInput->value,
                    Issue::new(sprintf('This command has no %s `%s`.', $kind, $name), $argument->value->span),
                );
            }
        }
    }
}
