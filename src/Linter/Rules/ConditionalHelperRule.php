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
use function sprintf;

/**
 * Turns `if ($x) { abort(404); }` into `abort_if($x, 404)`, and does the same for `report()`.
 */
final class ConditionalHelperRule implements Rule
{
    /** @param 'abort'|'report' $function */
    public function __construct(
        private readonly string $function,
    ) {}

    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            $this->function . '-if',
            sprintf('Use %s_if()', $this->function),
            sprintf('Use `%1$s_if()` for an `if` that only calls `%1$s()`.', $this->function),
            NodeKind::If,
        );
    }

    public function lint(LintContext $context): void
    {
        $source = $context->file;
        $condition = $context->getChildren()[1] ?? null;
        $call = $this->findCall($context->node, $source);
        $list = $call === null ? null : SyntaxHelper::getArgumentList($call, $source);
        if ($condition === null || $call === null || $list === null) {
            return;
        }

        $operand = $this->getNegatedOperand($condition, $source);
        $helper = FunctionNameHelper::write($this->function . ($operand === null ? '_if' : '_unless'), $call, $source);
        $condition = $operand ?? $condition;
        $issue = RewriteHelper::attach(
            Issue::new(sprintf('This `if` only calls `%s()`.', $this->function), $call->callee->span)->withHelp(sprintf(
                'Use `%s()`.',
                $helper,
            )),
            $source,
            [
                TextEdit::replace(new Span($context->node->span->start, $condition->span->start), $helper . '('),
                TextEdit::replace(new Span($condition->span->end, $call->arguments[0]->node->span->start), ', '),
                TextEdit::replace(new Span($list->span->end, $context->node->span->end), ';'),
            ],
        );
        if ($issue !== null) {
            $context->report($issue);
        }
    }

    /** The helpers get their arguments even if nothing is wrong, so those have to be constants. */
    private function findCall(Node $if, SourceFile $source): ?CallExpression
    {
        $body = $source->getChildren($if)[2] ?? null;
        $body = $body === null ? null : $source->getChildren($body)[0] ?? null;
        $statements = $body?->kind === NodeKind::IfStatementBody ? $source->getChildren($body) : [];
        $statement = count($statements) === 1 ? $source->getChildren($statements[0])[0] ?? null : null;
        if ($statement?->kind === NodeKind::Block) {
            $statements = $source->getChildren($statement);
            $statement = count($statements) === 1 ? $source->getChildren($statements[0])[0] ?? null : null;
        }

        [$expression, $end] = [
            ...($statement?->kind === NodeKind::ExpressionStatement ? $source->getChildren($statement) : []),
            null,
            null,
        ];
        $call = $expression === null ? null : SyntaxHelper::unwrap($expression, $source);
        if ($call?->kind !== NodeKind::FunctionCall || $end === null || $source->getText($end) !== ';') {
            return null;
        }

        $call = CallExpression::fromNode($source, $call);
        foreach ($call->arguments as $argument) {
            if ($argument->unpacked || !SyntaxHelper::isConstant($argument->value, $source)) {
                return null;
            }
        }

        return $call->arguments !== [] && FunctionNameHelper::find($call, $source, $this->function) !== null
            ? $call
            : null;
    }

    private function getNegatedOperand(Node $condition, SourceFile $source): ?Node
    {
        $condition = SyntaxHelper::unwrap($condition, $source);
        [$operator, $operand] = [
            ...($condition->kind === NodeKind::UnaryPrefix ? $source->getChildren($condition) : []),
            null,
            null,
        ];
        if ($operator === null || $operand === null || $source->getText($operator) !== '!') {
            return null;
        }

        $inner = SyntaxHelper::unwrap($operand, $source);

        return $inner->kind === NodeKind::Parenthesized ? $source->getChildren($inner)[0] ?? $operand : $operand;
    }
}
