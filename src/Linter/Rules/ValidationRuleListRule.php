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
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function array_map;
use function explode;
use function implode;
use function in_array;
use function str_contains;
use function strtolower;
use function substr;

/**
 * Turns `'required|string'` into `['required', 'string']` where you call `validate()`.
 *
 * Mago itself has `prefer-array-validation-rules` for a `rules()` method.
 */
final class ValidationRuleListRule implements Rule
{
    /** Where each of them takes its rules, which may come after the request. */
    private const array POSITIONS = ['make' => [1], 'validate' => [0, 1], 'validatewithbag' => [1, 2]];

    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'validation-rule-list',
            'Use arrays for validation rules',
            'Use an array for validation rules instead of a string with `|` in it.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        foreach (SyntaxHelper::search(
            $context->file,
            '/(?:validate|validator|validateWithBag|make)\s*\(/i',
            NodeKind::FunctionCall,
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
        $safety = $this->getSafety($call, $source);
        $rules = $safety === null ? null : $this->findRules($call, $source);
        if ($safety === null || $rules === null) {
            return;
        }

        foreach ($source->getChildren($rules) as $element) {
            $element = $source->getChildren($element)[0] ?? $element;
            $value = $element->kind === NodeKind::KeyValueArrayElement
                ? $source->getChildren($element)[1] ?? null
                : null;
            $list = $value === null ? null : $this->split($value, $source);
            if ($value === null || $list === null) {
                continue;
            }

            $issue = RewriteHelper::attach(
                Issue::new('These are a few rules in one string.', $value->span)->withHelp(
                    'Put each of them in an array.',
                ),
                $source,
                [TextEdit::replace($value->span, $list)],
                $safety,
            );
            if ($issue !== null) {
                $context->report($issue);
            }
        }
    }

    /** Null if this is not about validation, and unsafe if only the names say that it is. */
    private function getSafety(CallExpression $call, SourceFile $source): ?Safety
    {
        if ($call->isFunction()) {
            return FunctionNameHelper::find($call, $source, 'validator') === null ? null : Safety::Safe;
        }

        $method = strtolower((string) $call->getName($source));
        if (SyntaxHelper::isFacadeCall($call, 'Validator', $source)) {
            return in_array($method, ['make', 'validate'], strict: true) ? Safety::Safe : null;
        }

        if ($call->receiver === null || !in_array($method, ['validate', 'validatewithbag'], strict: true)) {
            return null;
        }

        $request = CallExpression::fromExpression($source, $call->receiver);
        if (
            SyntaxHelper::isFacadeCall($call, 'Request', $source)
            || $request !== null
            && $request->arguments === []
            && FunctionNameHelper::find($request, $source, 'request') !== null
        ) {
            return Safety::Safe;
        }

        return in_array($source->getText($call->receiver), ['$request', '$this'], strict: true)
            ? Safety::PotentiallyUnsafe
            : null;
    }

    private function findRules(CallExpression $call, SourceFile $source): ?Node
    {
        $method = strtolower((string) $call->getName($source));
        $positions = $call->isFunction() || SyntaxHelper::isFacadeCall($call, 'Validator', $source)
            ? self::POSITIONS['make']
            : self::POSITIONS[$method] ?? [];
        foreach ($positions as $position) {
            $argument = $call->getArgument($position, 'rules');
            if ($argument !== null && !$argument->unpacked && $argument->value->kind === NodeKind::Array) {
                return $argument->value;
            }
        }

        return null;
    }

    /** A pattern with a `|` in it is broken already, and this would only make that official. */
    private function split(Node $node, SourceFile $source): ?string
    {
        $value = SyntaxHelper::getString($node, $source) ?? '';
        $rules = explode('|', $value);
        if (!str_contains($value, '|') || in_array('', $rules, strict: true) || str_contains($value, 'regex:')) {
            return null;
        }

        $quote = substr($source->getText($node), offset: 0, length: 1);

        return '[' . implode(', ', array_map(static fn(string $rule): string => $quote . $rule . $quote, $rules)) . ']';
    }
}
