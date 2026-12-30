<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\FetchHelper;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\EnumeratesValues;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\SourceFile;
use ReflectionClass;

use function array_filter;
use function class_exists;
use function count;
use function in_array;
use function is_a;
use function sprintf;
use function strtolower;

/**
 * Reports `->get()->count()` and other work that the database does better, and
 * `toArray()` where `all()` does the same.
 */
final class ReportCollectionCalls implements MethodCallAnalysisHook
{
    /** What the query calls them. The others may not give the same result. */
    private const REPLACEMENTS = [
        'count' => 'count',
        'first' => 'first',
        'isempty' => 'doesntExist',
        'isnotempty' => 'exists',
    ];

    /** @param list<Rule> $rules */
    public function __construct(
        private readonly FetchHelper $fetches,
        private readonly array $rules,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([Collection::class, ModelCollection::class, EnumeratesValues::class] as $class) {
            foreach (['first', 'toArray', ...FetchHelper::QUERIES, ...FetchHelper::COLUMNS] as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::ReceiverType,
            FileAnalysisRequirement::ArgumentTypes,
            FileAnalysisRequirement::SourceText,
            FileAnalysisRequirement::TargetSubtree,
        ];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        $method = (string) $call->getName($context->source);
        $collection = $context->receiverType->atomicTypes[0] ?? null;
        if (
            count($context->receiverType->atomicTypes ?? []) !== 1
            || !$collection instanceof NamedObjectType
            || !is_a($collection->name, Collection::class, allow_string: true)
        ) {
            return;
        }

        $span = ($call->member ?? $context->node)->span;
        $issue = match (true) {
            $this->isUselessToArray($method, $collection) => [
                Rule::UnnecessaryToArray,
                Issue::new('Nothing in this collection has to be turned into an array.', $span)->withHelp(
                    'Use `all()`.',
                )->withEdit(TextEdit::replace($span, 'all')),
            ],
            $this->fetches->isQueryable($call, strtolower($method), $collection, $context) => [
                Rule::UnnecessaryCollectionCall,
                $this->withFix(
                    Issue::new(sprintf('`%s()` runs after everything is loaded.', $method), $span)->withHelp(
                        'Let the database do this, before the rows are fetched.',
                    ),
                    $call,
                    strtolower($method),
                    $context->source,
                ),
            ],
            default => null,
        };
        if ($issue !== null && in_array($issue[0], $this->rules, strict: true)) {
            $context->report(Level::Error, $issue[0]->value, $issue[1]);
        }
    }

    /**
     * Drops the `get()`. This is right for the query at hand, but if that is a
     * variable then it may have a limit or groups that cannot be seen here.
     */
    private function withFix(Issue $issue, CallExpression $call, string $method, SourceFile $source): Issue
    {
        $fetch = $call->receiver === null ? null : CallExpression::fromExpression($source, $call->receiver);
        $replacement = self::REPLACEMENTS[$method] ?? null;
        if (
            $replacement === null
            || $fetch?->receiver === null
            || $fetch->member === null
            || $call->member === null
            || $fetch->arguments !== []
            || !in_array(strtolower((string) $fetch->getName($source)), ['get', 'all'], strict: true)
        ) {
            return $issue;
        }

        $edit = $fetch->isStaticMethod()
            ? TextEdit::replace($fetch->member->span, 'query')
            : TextEdit::delete(new Span($fetch->receiver->span->end, $fetch->node->span->end));

        return $issue
            ->withEdit($edit->withSafety(Safety::PotentiallyUnsafe))
            ->withEdit(TextEdit::replace($call->member->span, $replacement)->withSafety(Safety::PotentiallyUnsafe));
    }

    private function isUselessToArray(string $method, NamedObjectType $collection): bool
    {
        $values = $collection->parameters[1]->atomicTypes ?? [];

        return (
            strtolower($method) === 'toarray'
            && $values !== []
            && array_filter($values, $this->isPlain(...)) === $values
        );
    }

    /** Whether it is certainly not something with a `toArray()` of its own. */
    private function isPlain(AtomicType $type): bool
    {
        return match (true) {
            $type instanceof NamedObjectType => class_exists($type->name)
                && (new ReflectionClass($type->name))->isFinal()
                && !is_a($type->name, Arrayable::class, allow_string: true),
            $type instanceof SimpleAtomicType => $type->kind === SimpleAtomicTypeKind::Null,
            default => $type instanceof ScalarType || $type instanceof KeyedArrayType || $type instanceof ListType,
        };
    }
}
