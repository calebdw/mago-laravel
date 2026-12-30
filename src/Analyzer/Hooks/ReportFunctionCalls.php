<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\Application;
use Closure;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\NodeAnalysisHook;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\NodeKind;

use function count;
use function in_array;
use function ltrim;
use function preg_match;
use function str_contains;
use function strtolower;

/**
 * Reports `env()` outside of the config files, and calls to `value()` and `with()` that do nothing.
 */
final class ReportFunctionCalls implements NodeAnalysisHook
{
    /** @param list<Rule> $rules */
    public function __construct(
        private readonly Application $application,
        private readonly array $rules,
    ) {}

    public function getTargets(): array
    {
        return [NodeKind::FunctionCall];
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::ArgumentTypes,
            FileAnalysisRequirement::SourceText,
            FileAnalysisRequirement::TargetSubtree,
        ];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        $issue = match (strtolower(ltrim((string) $call->getName($context->source), characters: '\\'))) {
            'env' => $this->checkEnv($call, $context),
            'value', 'with' => $this->checkConstruct($call, $context),
            default => null,
        };
        if ($issue !== null) {
            $context->report(Level::Error, $issue[0]->value, $issue[1]);
        }
    }

    /** @return array{Rule, Issue}|null */
    private function checkEnv(CallExpression $call, NodeAnalysisContext $context): ?array
    {
        if (
            !in_array(Rule::EnvCallOutsideConfig, $this->rules, strict: true) || $this->isConfig($context->source->path)
        ) {
            return null;
        }

        return [
            Rule::EnvCallOutsideConfig,
            Issue::new('`env()` returns null here once your config is cached.', $call->node->span)->withHelp(
                'Read it in a config file, and use `config()` here.',
            ),
        ];
    }

    /** @return array{Rule, Issue}|null */
    private function checkConstruct(CallExpression $call, NodeAnalysisContext $context): ?array
    {
        $argument = $call->arguments[0] ?? null;
        if (
            count($call->arguments) !== 1
            || $argument === null
            || $argument->unpacked
            || !in_array(Rule::UselessConstruct, $this->rules, strict: true)
        ) {
            return null;
        }

        $name = (string) $call->getName($context->source);
        if (
            strtolower(ltrim($name, characters: '\\')) === 'value'
            && !$this->isPlain($context->argumentTypes[0] ?? null)
        ) {
            return null;
        }

        return [
            Rule::UselessConstruct,
            $this->withFix(
                Issue::new('`' . $name . '()` just gives this back.', $call->node->span)->withHelp(
                    'Use the value itself.',
                ),
                $call->node->span,
                $argument->value->span,
                $context->source->getText($argument->value),
            ),
        ];
    }

    /** Keeps the argument, in parentheses unless it cannot need them. */
    private function withFix(Issue $issue, Span $call, Span $value, string $text): Issue
    {
        $isSimple = preg_match('/^(?:\$?[\w\\\\]+|\'[^\']*\'|\$\w+(?:->\w+)+)$/', $text) === 1;

        return $issue
            ->withEdit(TextEdit::replace(new Span($call->start, $value->start), $isSimple ? '' : '('))
            ->withEdit(TextEdit::replace(new Span($value->end, $call->end), $isSimple ? '' : ')'));
    }

    /** Packages of an application have a config directory of their own. */
    private function isConfig(string $path): bool
    {
        return (
            str_contains('/' . $path, '/config/')
            || str_contains($this->application->basePath . '/' . $path, $this->application->boot()->configPath())
        );
    }

    /** Whether it is certainly not a closure. */
    private function isPlain(?Type $type): bool
    {
        foreach ($type->atomicTypes ?? [] as $atomicType) {
            $isPlain =
                $atomicType instanceof ScalarType
                || $atomicType instanceof KeyedArrayType
                || $atomicType instanceof ListType
                || $atomicType instanceof NamedObjectType && $atomicType->name !== Closure::class;
            if (!$isPlain) {
                return false;
            }
        }

        return $type !== null;
    }
}
