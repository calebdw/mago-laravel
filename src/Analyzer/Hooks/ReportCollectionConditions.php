<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\FrameworkMethodHelper;
use CalebDW\MagoLaravel\Support\RewriteHelper;
use CalebDW\MagoLaravel\Support\SyntaxHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Traits\EnumeratesValues;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function in_array;
use function is_a;
use function preg_match;
use function sprintf;
use function str_contains;
use function strtolower;

/**
 * Reports `$posts->count() === 0` and `! $posts->contains($post)`, as a collection has words for both.
 */
final class ReportCollectionConditions implements MethodCallAnalysisHook
{
    private const OPPOSITES = [
        'contains' => 'doesntContain',
        'containsstrict' => 'doesntContainStrict',
        'doesntcontain' => 'contains',
        'doesntcontainstrict' => 'containsStrict',
        'isempty' => 'isNotEmpty',
        'isnotempty' => 'isEmpty',
    ];

    /** With the count in front. */
    private const COMPARISONS = [
        '=== 0' => 'isEmpty',
        '== 0' => 'isEmpty',
        '<= 0' => 'isEmpty',
        '< 1' => 'isEmpty',
        '!== 0' => 'isNotEmpty',
        '!= 0' => 'isNotEmpty',
        '> 0' => 'isNotEmpty',
        '>= 1' => 'isNotEmpty',
    ];

    private const FLIPPED = ['<' => '>', '>' => '<', '<=' => '>=', '>=' => '<='];

    /** @param list<Rule> $rules */
    public function __construct(
        private readonly array $rules,
    ) {}

    public function getTargets(): array
    {
        $methods = [
            ...(in_array(Rule::CollectionCountComparison, $this->rules, strict: true) ? ['count'] : []),
            ...(in_array(Rule::NegatedCollectionCall, $this->rules, strict: true) ? self::OPPOSITES : []),
        ];
        $targets = [];
        foreach ([Collection::class, LazyCollection::class, EnumeratesValues::class] as $class) {
            foreach ($methods as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::ReceiverType,
            FileAnalysisRequirement::SourceText,
            FileAnalysisRequirement::TargetSubtree,
        ];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        $method = strtolower((string) $call->getName($context->source));
        if (!$this->isInCondition($call->node->span, $method, $context->source)) {
            return;
        }

        // What is around the call is not in the part of the file that comes with it.
        $source = $context->analysis->getSourceFile();
        [$node, $condition] = $this->findCondition($call->node, $source);
        $replacement = match ($condition?->kind) {
            NodeKind::Binary => $method === 'count' ? $this->getComparison($condition, $node, $source) : null,
            NodeKind::UnaryPrefix => SyntaxHelper::isNegated($condition, $source)
                ? null
                : self::OPPOSITES[$method] ?? null,
            default => null,
        };
        if (
            $replacement === null
            || $condition === null
            || $call->member === null
            || str_contains($source->getText($call->node), '?->')
            || !$this->isCollection($context->receiverType, $method, $replacement)
        ) {
            return;
        }

        $rule = $method === 'count' ? Rule::CollectionCountComparison : Rule::NegatedCollectionCall;
        $issue = RewriteHelper::attach(
            Issue::new(sprintf('This is what `%s()` is for.', $replacement), $condition->span)->withHelp(sprintf(
                'Use `%s()`.',
                $replacement,
            )),
            $source,
            [
                TextEdit::delete(new Span($condition->span->start, $node->span->start)),
                TextEdit::replace($call->member->span, $replacement),
                TextEdit::delete(new Span($node->span->end, $condition->span->end)),
            ],
        );
        if ($issue !== null) {
            $context->report(Level::Error, $rule->value, $issue);
        }
    }

    /** A quick look at the text around it. */
    private function isInCondition(Span $call, string $method, SourceFile $source): bool
    {
        if ($method !== 'count') {
            return SyntaxHelper::isPrecededBy($call, '/!\s*$/D', $source);
        }

        return (
            preg_match('/\G\s*(?:[<>]=?|[!=]==?)\s*[01]\b/', $source->contents, offset: $call->end) === 1
            || SyntaxHelper::isPrecededBy($call, '/\b[01]\s*(?:[<>]=?|[!=]==?)\s*$/D', $source)
        );
    }

    /** @return array{Node, Node|null} The call as part of what it is in, and that. */
    private function findCondition(Node $call, SourceFile $source): array
    {
        $node = SyntaxHelper::findAt($call, $source) ?? $call;
        $parent = $source->getParent($node);
        while ($parent !== null && in_array($parent->kind, [NodeKind::Call, NodeKind::Expression], strict: true)) {
            $node = $parent;
            $parent = $source->getParent($node);
        }

        return [$node, $parent];
    }

    private function getComparison(Node $comparison, Node $count, SourceFile $source): ?string
    {
        [$left, $operator, $right] = [...$source->getChildren($comparison), null, null, null];
        if ($left === null || $operator === null || $right === null) {
            return null;
        }

        $sign = $source->getText($operator);

        return $left->id === $count->id
            ? self::COMPARISONS[$sign . ' ' . $source->getText($right)] ?? null
            : self::COMPARISONS[(self::FLIPPED[$sign] ?? $sign) . ' ' . $source->getText($left)] ?? null;
    }

    private function isCollection(?Type $receiver, string $method, string $replacement): bool
    {
        foreach ($receiver->atomicTypes ?? [] as $type) {
            if (
                !$type instanceof NamedObjectType
                || !is_a($type->name, Enumerable::class, allow_string: true)
                || !FrameworkMethodHelper::areUntouched($type->name, $method, $replacement)
            ) {
                return false;
            }
        }

        return $receiver !== null;
    }
}
