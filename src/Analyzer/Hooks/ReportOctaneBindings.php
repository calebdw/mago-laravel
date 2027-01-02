<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\StaleServiceReader;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\App;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function in_array;
use function preg_match;
use function preg_quote;
use function strtolower;

/**
 * Reports `singleton(Report::class, fn($app) => new Report($app))`, which Octane keeps for the next request.
 */
final class ReportOctaneBindings implements MethodCallAnalysisHook
{
    public function getTargets(): array
    {
        $targets = [];
        foreach ([App::class, Container::class] as $class) {
            foreach (['singleton', 'singletonIf', 'scoped', 'scopedIf', 'bind', 'bindIf'] as $method) {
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
        // Laravel reads the class from the return type when there is only a closure.
        $argument = $call->getArgument(1, 'concrete') ?? $call->getArgument(0, 'abstract');
        $closure = $argument === null ? null : $this->findClosure($argument->value, $context->source);
        if ($closure === null) {
            return;
        }

        $isShared = in_array(
            strtolower((string) $call->getName($context->source)),
            ['singleton', 'singletonif'],
            strict: true,
        );
        $container = $isShared ? $this->findContainer($closure, $context->source) : null;
        foreach (StaleServiceReader::read($closure, $container, $context) as $value) {
            $issue = Issue::new('With Octane, later requests still get this one.', $value->span);

            $context->report(
                Level::Error,
                Rule::OctaneCompatibility->value,
                $issue
                    ->withHelp(
                        $isShared
                            ? 'Use `scoped()` or `bind()` with the `$app` that the closure gets, or pass a closure that looks it up.'
                            : 'Use the `$app` that the closure gets instead of `$this->app`.',
                    )
                    ->withLink('https://laravel.com/docs/octane#dependency-injection-and-octane'),
            );
        }
    }

    private function findClosure(Node $value, SourceFile $source): ?Node
    {
        while (in_array($value->kind, [NodeKind::Expression, NodeKind::Parenthesized], strict: true)) {
            $child = $source->getChildren($value)[0] ?? null;
            if ($child === null) {
                return null;
            }

            $value = $child;
        }

        return in_array($value->kind, [NodeKind::Closure, NodeKind::ArrowFunction], strict: true) ? $value : null;
    }

    /** The name of the first parameter, unless the closure puts something else in it. */
    private function findContainer(Node $closure, SourceFile $source): ?string
    {
        foreach ($source->getChildren($closure) as $list) {
            if ($list->kind !== NodeKind::FunctionLikeParameterList) {
                continue;
            }

            $variable = $source->getFirstDescendant($list, NodeKind::DirectVariable);
            $name = $variable === null ? null : $source->getText($variable);

            return $name === null
            || preg_match('/' . preg_quote($name, delimiter: '/') . '\s*=(?![=>])/', $source->getText($closure)) === 1
                ? null
                : $name;
        }

        return null;
    }
}
