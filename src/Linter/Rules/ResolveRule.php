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
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;

use function preg_match;

/**
 * Turns `app(Mailer::class)` into `resolve(Mailer::class)`.
 */
final class ResolveRule implements Rule
{
    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'resolve',
            'Use resolve()',
            'Use `resolve()` to get a class from the container, and `app()` for the application.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        foreach (SyntaxHelper::search($context->file, '/\bapp\s*\(/i', NodeKind::FunctionCall) as $node) {
            $this->check($node, $context);
        }
    }

    private function check(Node $node, LintContext $context): void
    {
        $source = $context->file;
        $call = CallExpression::fromNode($source, $node);
        if (
            !SyntaxHelper::hasPlainArguments($call, minimum: 1, maximum: 2)
            || preg_match('/^[\w\\\\]+::class$/Di', $source->getText($call->arguments[0]->value)) !== 1
            || FunctionNameHelper::find($call, $source, 'app') === null
        ) {
            return;
        }

        $issue = RewriteHelper::attach(
            Issue::new('This gets a class from the container.', $call->callee->span)->withHelp('Use `resolve()`.'),
            $source,
            [TextEdit::replace($call->callee->span, FunctionNameHelper::write('resolve', $call, $source))],
        );
        if ($issue !== null) {
            $context->report($issue);
        }
    }
}
