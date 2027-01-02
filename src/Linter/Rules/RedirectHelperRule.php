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

use function sprintf;
use function strtolower;

/**
 * Turns `redirect()->back()` into `back()` and `redirect()->route('home')` into `to_route('home')`.
 */
final class RedirectHelperRule implements Rule
{
    private const HELPERS = ['back' => 'back', 'route' => 'to_route'];

    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'redirect-helper',
            'Use back() and to_route()',
            'Use `back()` and `to_route()` instead of going through `redirect()`.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        foreach (SyntaxHelper::search(
            $context->file,
            '/redirect/i',
            NodeKind::MethodCall,
            NodeKind::StaticMethodCall,
        ) as $node) {
            $this->check($node, $context);
        }
    }

    private function check(Node $node, LintContext $context): void
    {
        $source = $context->file;
        $call = CallExpression::fromNode($source, $node);
        $helper = self::HELPERS[strtolower((string) $call->getName($source))] ?? null;
        if ($helper === null || $call->receiver === null || $call->member === null) {
            return;
        }

        $redirect = CallExpression::fromExpression($source, $call->receiver);
        $isHelper =
            $redirect !== null
            && $redirect->arguments === []
            && FunctionNameHelper::find($redirect, $source, 'redirect') !== null;
        if (!$isHelper && !SyntaxHelper::isFacadeCall($call, 'Redirect', $source)) {
            return;
        }

        $name = FunctionNameHelper::write($helper, $isHelper ? $redirect : $call, $source);
        $issue = RewriteHelper::attach(
            Issue::new('There is a shorter way to redirect here.', $call->member->span)->withHelp(sprintf(
                'Use `%s()`.',
                $name,
            )),
            $source,
            [TextEdit::replace(new Span($call->node->span->start, $call->member->span->end), $name)],
        );
        if ($issue !== null) {
            $context->report($issue);
        }
    }
}
