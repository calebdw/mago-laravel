<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Analyzer\Providers\ModelCallProvider;
use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\CallReceiverHelper;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\SourceFile;
use ReflectionClass;

use function is_a;
use function preg_match;

/**
 * Reports `User::make()`, which sets up a query only to throw it away.
 */
final class ReportModelMake implements MethodCallAnalysisHook
{
    public function __construct(
        private readonly CallReceiverHelper $receivers,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(Model::class, 'make'),
            MethodTarget::exact(ModelCallProvider::QUERIES, 'make'),
        ];
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::ReceiverType,
            FileAnalysisRequirement::SourceText,
            FileAnalysisRequirement::TargetSubtree,
        ];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        $model = $this->receivers->get($call, $context)[0]->name ?? '';
        if (
            !$call->isStaticMethod()
            || !is_a($model, Model::class, allow_string: true)
            || (new ReflectionClass($model))->hasMethod('make')
        ) {
            return;
        }

        $issue = Issue::new(
            '`make()` starts a query just to create a model.',
            ($call->member ?? $context->node)->span,
        )->withHelp('Use `new` instead, it takes the same attributes.');

        $context->report(Level::Error, Rule::ModelMake->value, $this->withFix($issue, $call, $context->source));
    }

    private function withFix(Issue $issue, CallExpression $call, SourceFile $source): Issue
    {
        $class = $call->receiver === null ? '' : $source->getText($call->receiver);
        if ($call->member === null || preg_match('/^(?:\$\w+|[\w\\\\]+)$/', $class) !== 1) {
            return $issue;
        }

        $span = $call->node->span;
        $name = new Span($span->start, $call->member->span->end);
        $isChained = preg_match('/\G\s*(?:\??->|::|\[)/', $source->contents, offset: $span->end) === 1;

        return $isChained
            ? $issue->withEdit(TextEdit::replace($name, '(new ' . $class))->withEdit(TextEdit::insert($span->end, ')'))
            : $issue->withEdit(TextEdit::replace($name, 'new ' . $class));
    }
}
