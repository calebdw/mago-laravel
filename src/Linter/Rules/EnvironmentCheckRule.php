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
use Mago\Sdk\Syntax\SourceFile;

use function count;
use function in_array;
use function is_numeric;
use function str_contains;
use function str_starts_with;
use function strtolower;

/**
 * Turns `app()->environment() === 'local'` into `app()->environment('local')`.
 */
final class EnvironmentCheckRule implements Rule
{
    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'environment-check',
            'Let environment() compare',
            'Pass the name to `environment()` instead of comparing what it returns.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        foreach (SyntaxHelper::search(
            $context->file,
            '/environment\s*\(\s*\)/i',
            NodeKind::Binary,
            NodeKind::FunctionCall,
        ) as $node) {
            $this->check($node, $context);
        }
    }

    private function check(Node $node, LintContext $context): void
    {
        $source = $context->file;
        $edits = $node->kind === NodeKind::Binary
            ? $this->rewriteComparison($node, $source)
            : $this->rewriteSearch($node, $source);
        if ($edits === []) {
            return;
        }

        $issue = RewriteHelper::attach(
            Issue::new('`environment()` can do this comparison.', $node->span)->withHelp('Pass it the name.'),
            $source,
            $edits,
        );
        if ($issue !== null) {
            $context->report($issue);
        }
    }

    /** @return list<TextEdit> */
    private function rewriteComparison(Node $node, SourceFile $source): array
    {
        [$left, $operator, $right] = [...$source->getChildren($node), null, null, null];
        $sign = $operator === null ? '' : $source->getText($operator);
        if ($left === null || $right === null || !in_array($sign, ['===', '==', '!==', '!='], strict: true)) {
            return [];
        }

        $list = $this->findEnvironment($left, $source);
        $name = $list === null ? $left : $right;
        $list ??= $this->findEnvironment($right, $source);
        if ($list === null || !$this->isName($name, $source)) {
            return [];
        }

        $edits = [TextEdit::replace($list->span, '(' . $source->getText($name) . ')')];
        if (str_starts_with($sign, '!')) {
            $edits[] = TextEdit::insert($node->span->start, '! ');
        }

        $edits[] = TextEdit::delete(
            $name === $left
                ? new Span($node->span->start, $right->span->start)
                : new Span($left->span->end, $node->span->end),
        );

        return $edits;
    }

    /** @return list<TextEdit> */
    private function rewriteSearch(Node $node, SourceFile $source): array
    {
        $call = CallExpression::fromNode($source, $node);
        if (
            !SyntaxHelper::hasPlainArguments($call, minimum: 2, maximum: 3)
            || FunctionNameHelper::find($call, $source, 'in_array') === null
        ) {
            return [];
        }

        [$environment, $names] = $call->arguments;
        $list = $this->findEnvironment($environment->value, $source);
        if (
            $list === null
            || !$this->areNames($names->value, $source)
            || count($call->arguments) === 3
            && !in_array(strtolower($source->getText($call->arguments[2]->value)), ['true', 'false'], strict: true)
        ) {
            return [];
        }

        return [
            TextEdit::delete(new Span($node->span->start, $environment->node->span->start)),
            TextEdit::replace(new Span($list->span->start, $names->node->span->start), '('),
            TextEdit::replace(new Span($names->node->span->end, $node->span->end), ')'),
        ];
    }

    /** The empty parentheses of a call that only asks for the name. */
    private function findEnvironment(Node $node, SourceFile $source): ?Node
    {
        $call = CallExpression::fromExpression($source, $node);
        if (
            $call === null
            || $call->node->span->start !== $node->span->start
            || $call->arguments !== []
            || $call->node->kind === NodeKind::NullSafeMethodCall
            || strtolower((string) $call->getName($source)) !== 'environment'
        ) {
            return null;
        }

        $app = $call->receiver === null ? null : CallExpression::fromExpression($source, $call->receiver);
        $isApplication =
            $app !== null && $app->arguments === [] && FunctionNameHelper::find($app, $source, 'app') !== null;

        return $isApplication || SyntaxHelper::isFacadeCall($call, 'App', $source)
            ? SyntaxHelper::getArgumentList($call, $source)
            : null;
    }

    private function areNames(Node $node, SourceFile $source): bool
    {
        foreach ($source->getChildren($node) as $element) {
            $element = $source->getChildren($element)[0] ?? $element;
            $value = $element->kind === NodeKind::ValueArrayElement ? $source->getChildren($element)[0] ?? null : null;
            if ($value === null || !$this->isName($value, $source)) {
                return false;
            }
        }

        return $node->kind === NodeKind::Array && $source->getChildren($node) !== [];
    }

    /** Laravel takes a `*` as a wildcard, which a comparison does not. */
    private function isName(Node $node, SourceFile $source): bool
    {
        $name = SyntaxHelper::getString($node, $source) ?? '';

        return $name !== '' && !is_numeric($name) && !str_contains($name, '*');
    }
}
