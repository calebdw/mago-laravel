<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter\Rules;

use CalebDW\MagoLaravel\Linter\RuleDefinitions;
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
 * Turns `Route::redirect('/a', '/b', 301)` into `Route::permanentRedirect('/a', '/b')`.
 */
final class PermanentRedirectRule implements Rule
{
    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'permanent-redirect',
            'Use permanentRedirect()',
            'Use `Route::permanentRedirect()` instead of a redirect with status 301.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        foreach (SyntaxHelper::search($context->file, '/301/i', NodeKind::StaticMethodCall) as $node) {
            $this->check($node, $context);
        }
    }

    private function check(Node $node, LintContext $context): void
    {
        $source = $context->file;
        $call = CallExpression::fromNode($source, $node);
        if (
            $call->member === null
            || !SyntaxHelper::hasPlainArguments($call, minimum: 3, maximum: 3)
            || $source->getText($call->arguments[2]->value) !== '301'
            || strtolower((string) $call->getName($source)) !== 'redirect'
            || !SyntaxHelper::isFacadeCall($call, 'Route', $source)
        ) {
            return;
        }

        $issue = RewriteHelper::attach(
            Issue::new('A redirect with status 301 is a permanent one.', $call->member->span)->withHelp(
                'Use `permanentRedirect()`, which says so.',
            ),
            $source,
            [
                TextEdit::replace($call->member->span, 'permanentRedirect'),
                TextEdit::delete(new Span($call->arguments[1]->node->span->end, $call->arguments[2]->node->span->end)),
            ],
        );
        if ($issue !== null) {
            $context->report($issue);
        }
    }
}
