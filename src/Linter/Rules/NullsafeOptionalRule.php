<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter\Rules;

use CalebDW\MagoLaravel\Linter\RuleDefinitions;
use CalebDW\MagoLaravel\Support\FunctionNameHelper;
use CalebDW\MagoLaravel\Support\RewriteHelper;
use CalebDW\MagoLaravel\Support\SyntaxHelper;
use CalebDW\MagoLaravel\Support\WriteContextHelper;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function count;
use function in_array;
use function strpos;

/**
 * Turns `optional($user)->name` into `$user?->name`.
 *
 * They differ for a value that is neither null nor an object, and for a property
 * that is not there, where `optional()` keeps quiet.
 */
final class NullsafeOptionalRule implements Rule
{
    private const array ACCESSES = [
        NodeKind::PropertyAccess,
        NodeKind::NullSafePropertyAccess,
        NodeKind::MethodCall,
        NodeKind::NullSafeMethodCall,
    ];

    /** What can be followed by `?->` as it is. */
    private const array PLAIN = [
        NodeKind::Variable,
        NodeKind::ArrayAccess,
        NodeKind::FunctionCall,
        NodeKind::StaticMethodCall,
        NodeKind::StaticPropertyAccess,
        NodeKind::Parenthesized,
        ...self::ACCESSES,
    ];

    private const array NEEDS_PARENTHESES = [
        NodeKind::Assignment,
        NodeKind::Binary,
        NodeKind::Conditional,
        NodeKind::Match,
    ];

    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'nullsafe-optional',
            'Use ?-> instead of optional()',
            'Use the nullsafe operator instead of `optional()`.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        $source = $context->file;
        foreach (self::ACCESSES as $kind) {
            foreach ($source->getNodes($kind) as $node) {
                $issue = $this->check($node, $source);
                if ($issue !== null) {
                    $context->report($issue);
                }
            }
        }
    }

    private function check(Node $access, SourceFile $source): ?Issue
    {
        [$receiver, $member] = [...$source->getChildren($access), null, null];
        $call = $receiver === null ? null : CallExpression::fromExpression($source, $receiver);
        $argument = $call->arguments[0] ?? null;
        if (
            $member === null
            || $call === null
            || $argument === null
            || $argument->unpacked
            || count($call->arguments) !== 1
            || FunctionNameHelper::find($call, $source, 'optional') === null
            || WriteContextHelper::isWritten($access, $source)
        ) {
            return null;
        }

        $kind = SyntaxHelper::unwrap($argument->value, $source)->kind;
        $needsParentheses = in_array($kind, self::NEEDS_PARENTHESES, strict: true);
        if (!$needsParentheses && !in_array($kind, self::PLAIN, strict: true)) {
            return null;
        }

        $between = new Span($call->node->span->end, $member->span->start);
        $edits = [
            TextEdit::replace(
                new Span($call->node->span->start, $argument->value->span->start),
                $needsParentheses ? '(' : '',
            ),
            TextEdit::replace(
                new Span($argument->value->span->end, $call->node->span->end),
                $needsParentheses ? ')' : '',
            ),
        ];
        $arrow = strpos($source->getText($between), needle: '->');
        if (in_array($access->kind, [NodeKind::PropertyAccess, NodeKind::MethodCall], strict: true)) {
            $edits[] = TextEdit::insert($between->start + (int) $arrow, '?');
        }

        return RewriteHelper::hasComment($between, $source)
            ? null
            : RewriteHelper::attach(
                Issue::new('PHP can skip null by itself.', $call->callee->span)->withHelp(
                    'Use `?->` instead of `optional()`.',
                ),
                $source,
                $edits,
                Safety::PotentiallyUnsafe,
            );
    }
}
