<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter\Rules;

use CalebDW\MagoLaravel\Linter\RuleDefinitions;
use CalebDW\MagoLaravel\Support\FunctionNameHelper;
use CalebDW\MagoLaravel\Support\RewriteHelper;
use CalebDW\MagoLaravel\Support\SyntaxHelper;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;

use function strtolower;

/**
 * Turns `now()->startOfDay()` into `today()`.
 */
final class TodayRule implements Rule
{
    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'today',
            'Use today()',
            'Use `today()` instead of `now()->startOfDay()`.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        foreach (SyntaxHelper::search($context->file, '/startOfDay/i', NodeKind::MethodCall) as $node) {
            $this->check($node, $context);
        }
    }

    private function check(Node $node, LintContext $context): void
    {
        $source = $context->file;
        $call = CallExpression::fromNode($source, $node);
        $now = $call->receiver === null ? null : CallExpression::fromExpression($source, $call->receiver);
        if (
            $now === null
            || $call->arguments !== []
            || strtolower((string) $call->getName($source)) !== 'startofday'
            || FunctionNameHelper::find($now, $source, 'now') === null
        ) {
            return;
        }

        $issue = RewriteHelper::attach(
            Issue::new('The start of today has a helper of its own.', $call->node->span)->withHelp('Use `today()`.'),
            $source,
            [
                TextEdit::replace($now->callee->span, FunctionNameHelper::write('today', $now, $source)),
                TextEdit::delete(new Span($now->node->span->end, $call->node->span->end)),
            ],
        );
        if ($issue !== null) {
            $context->report($issue);
        }
    }
}
