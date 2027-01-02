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
use Mago\Sdk\Syntax\NodeKind;

use function sprintf;
use function str_starts_with;

/**
 * Turns `! blank($x)` into `filled($x)`, and the other way around.
 */
final class FilledBlankRule implements Rule
{
    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'filled-blank',
            'Use filled() and blank()',
            'Use `filled()` instead of `! blank()`, and `blank()` instead of `! filled()`.',
            NodeKind::UnaryPrefix,
        );
    }

    public function lint(LintContext $context): void
    {
        $source = $context->file;
        $operand = $context->getChildren()[1] ?? null;
        $node = $operand === null ? null : SyntaxHelper::unwrap($operand, $source);
        if (
            $node?->kind !== NodeKind::FunctionCall
            || !str_starts_with($context->getText(), '!')
            || SyntaxHelper::isNegated($context->node, $source)
        ) {
            return;
        }

        $call = CallExpression::fromNode($source, $node);
        $function = FunctionNameHelper::find($call, $source, 'blank', 'filled');
        if ($function === null) {
            return;
        }

        $opposite = $function === 'blank' ? 'filled' : 'blank';
        $issue = RewriteHelper::attach(
            Issue::new(sprintf('This is what `%s()` is for.', $opposite), $context->node->span)->withHelp(sprintf(
                'Use `%s()`.',
                $opposite,
            )),
            $source,
            [TextEdit::replace(
                new Span($context->node->span->start, $call->callee->span->end),
                FunctionNameHelper::write($opposite, $call, $source),
            )],
        );
        if ($issue !== null) {
            $context->report($issue);
        }
    }
}
