<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\RequestVariableHelper;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Support\Facades\Auth;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\SourceFile;

use function ltrim;
use function preg_match;
use function sprintf;
use function strtolower;
use function substr;

/**
 * Reports `Auth::user()` and `auth()->user()` where you could use `$request->user()`.
 */
final class ReportAuthInRequestScope implements MethodCallAnalysisHook
{
    public function getTargets(): array
    {
        $targets = [];
        foreach ([Auth::class, AuthManager::class, Factory::class, Guard::class] as $class) {
            foreach (['check', 'guest', 'user'] as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::SourceText,
            FileAnalysisRequirement::TargetSubtree,
        ];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        if ($call->arguments !== [] || !$this->isDefaultGuard($call, $context->source)) {
            return;
        }

        $request = RequestVariableHelper::find(
            $context->analysis->getSourceFile(),
            $context->node->span,
            $context->codebase,
        );
        if ($request === null) {
            return;
        }

        $comparison = match (strtolower((string) $call->getName($context->source))) {
            'check' => ' !== null',
            'guest' => ' === null',
            default => '',
        };
        $replacement = $request . '->user()' . $comparison;
        $span = $context->node->span;

        $context->report(
            Level::Error,
            Rule::AuthInRequestScope->value,
            Issue::new('You have the request here, and that knows the user.', $span)->withHelp(sprintf(
                'Use `%s`.',
                $replacement,
            ))->withEdit(TextEdit::replace(
                $span,
                $comparison === '' || $this->canStandAlone($context->source, $span)
                    ? $replacement
                    : '(' . $replacement . ')',
            )->withSafety(Safety::PotentiallyUnsafe)),
        );
    }

    /** `auth('admin')` and a guard in a variable are for someone else. */
    private function isDefaultGuard(CallExpression $call, SourceFile $source): bool
    {
        if ($call->isStaticMethod()) {
            return $call->receiver !== null && $source->getResolvedName($call->receiver)?->name === Auth::class;
        }

        $helper = $call->receiver === null ? null : CallExpression::fromExpression($source, $call->receiver);

        return (
            $helper?->isFunction() === true
            && $helper->arguments === []
            && strtolower(ltrim((string) $helper->getName($source), characters: '\\')) === 'auth'
        );
    }

    /** Whether a comparison there needs no parentheses. */
    private function canStandAlone(SourceFile $source, Span $span): bool
    {
        $before = substr($source->contents, offset: 0, length: $span->start);

        return (
            preg_match('/(?:[(\[,;{}]|(?<![=!<>])=|=>|&&|\|\||\breturn)\s*$/', $before) === 1
            && preg_match('/\G\s*(?:[)\],;]|&&|\|\||\?(?!\?|->))/', $source->contents, offset: $span->end) === 1
        );
    }
}
