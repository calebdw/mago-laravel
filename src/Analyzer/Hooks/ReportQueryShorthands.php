<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Analyzer\Providers\ModelCallProvider;
use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\CallReceiverHelper;
use CalebDW\MagoLaravel\Support\FrameworkMethodHelper;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use CalebDW\MagoLaravel\Support\ModelHelper;
use CalebDW\MagoLaravel\Support\RewriteHelper;
use CalebDW\MagoLaravel\Support\SyntaxHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\SourceFile;

use function count;
use function is_a;
use function method_exists;
use function sprintf;
use function strtolower;

/**
 * Reports `where('deleted_at', null)` and `orderBy('created_at', 'desc')`, as a query has words for both.
 */
final class ReportQueryShorthands implements MethodCallAnalysisHook
{
    private const NULL_CHECKS = [
        'where' => ['whereNull', 'whereNotNull'],
        'orwhere' => ['orWhereNull', 'orWhereNotNull'],
    ];

    public function __construct(
        private readonly CallReceiverHelper $receivers,
        private readonly BuilderCallHelper $calls,
        private readonly ModelBuilderHelper $builders,
        private readonly ModelHelper $models,
        private readonly Rule $rule,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ($this->getMethods() as $method) {
            $targets[] = MethodTarget::exact(QueryBuilder::class, $method);
            $targets[] = MethodTarget::exact(Builder::class, $method);
            $targets[] = MethodTarget::exact(Relation::class, $method);
            $targets[] = MethodTarget::exact(ModelCallProvider::QUERIES, $method);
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
        $replacement = match ($this->rule) {
            Rule::OrderByCreatedAt => $this->getOrder($call, $method, $context->source),
            Rule::WhereIlikeComparison => $this->getLike($call, $method, $context->source),
            default => $this->getNullCheck($call, $method, $context->source),
        };
        $list = SyntaxHelper::getArgumentList($call, $context->source);
        $receivers = $this->receivers->get($call, $context);
        if ($replacement === null || $call->member === null || $list === null || count($receivers) !== 1) {
            return;
        }

        $receiver = $receivers[0];
        $model = $this->calls->getModel($receiver, $context->codebase);
        if (
            !$this->isFromLaravel($receiver, $model, [$method, $replacement])
            || $this->rule === Rule::OrderByCreatedAt
            && $model !== null
            && $this->models->getModelInstance($model->name)?->getCreatedAtColumn() !== 'created_at'
        ) {
            return;
        }

        $issue = RewriteHelper::attach(
            Issue::new(sprintf('There is `%s()` for this.', $replacement), $call->member->span)->withHelp(sprintf(
                'Use `%s()`.',
                $replacement,
            )),
            $context->source,
            [TextEdit::replace($call->member->span, $replacement), $this->getArgumentEdit($call, $list)],
            $this->isSafe($call, $model, $context) ? Safety::Safe : Safety::PotentiallyUnsafe,
        );
        if ($issue !== null) {
            $context->report(Level::Error, $this->rule->value, $issue);
        }
    }

    /** @return non-empty-list<string> */
    private function getMethods(): array
    {
        return $this->rule === Rule::OrderByCreatedAt ? ['orderBy', 'orderByDesc'] : ['where', 'orWhere'];
    }

    private function getArgumentEdit(CallExpression $call, Node $list): TextEdit
    {
        return match ($this->rule) {
            Rule::OrderByCreatedAt => TextEdit::replace($list->span, '()'),
            Rule::WhereIlikeComparison => TextEdit::delete(
                new Span($call->arguments[1]->node->span->start, $call->arguments[2]->node->span->start),
            ),
            default => TextEdit::replace(new Span($call->arguments[0]->node->span->end, $list->span->end), ')'),
        };
    }

    private function isSafe(CallExpression $call, ?NamedObjectType $model, NodeAnalysisContext $context): bool
    {
        return match ($this->rule) {
            // With a join, a model puts its table in front of the column.
            Rule::OrderByCreatedAt => $model === null,
            // A query or an expression only works with `where()`.
            Rule::WhereIlikeComparison => $this->isString($call->arguments[2]->value, $context),
            default => true,
        };
    }

    private function isString(Node $value, NodeAnalysisContext $context): bool
    {
        $node = SyntaxHelper::findAt($value, $context->analysis->getSourceFile());
        $types = $node === null ? [] : $context->analysis->getExpressionType($node)->atomicTypes ?? [];
        foreach ($types as $type) {
            if (!$type instanceof ScalarType || $type->kind !== ScalarTypeKind::String) {
                return false;
            }
        }

        return $types !== [];
    }

    private function getLike(CallExpression $call, string $method, SourceFile $source): ?string
    {
        if (
            !SyntaxHelper::hasPlainArguments($call, minimum: 3, maximum: 3)
            || SyntaxHelper::getString($call->arguments[0]->value, $source) === null
        ) {
            return null;
        }

        return match (strtolower((string) SyntaxHelper::getString($call->arguments[1]->value, $source))) {
            'ilike' => $method === 'where' ? 'whereLike' : 'orWhereLike',
            'not ilike' => $method === 'where' ? 'whereNotLike' : 'orWhereNotLike',
            default => null,
        };
    }

    private function getOrder(CallExpression $call, string $method, SourceFile $source): ?string
    {
        if (
            !SyntaxHelper::hasPlainArguments($call, minimum: 1, maximum: $method === 'orderby' ? 2 : 1)
            || SyntaxHelper::getString($call->arguments[0]->value, $source) !== 'created_at'
        ) {
            return null;
        }

        $direction = $call->arguments[1] ?? null;
        $default = $method === 'orderby' ? 'asc' : 'desc';

        return match (
            $direction === null ? $default : strtolower((string) SyntaxHelper::getString($direction->value, $source))
        ) {
            'asc' => 'oldest',
            'desc' => 'latest',
            default => null,
        };
    }

    private function getNullCheck(CallExpression $call, string $method, SourceFile $source): ?string
    {
        $count = count($call->arguments);
        if (
            !SyntaxHelper::hasPlainArguments($call, minimum: 2, maximum: 3)
            || SyntaxHelper::getString($call->arguments[0]->value, $source) === null
            || strtolower($source->getText($call->arguments[$count - 1]->value)) !== 'null'
        ) {
            return null;
        }

        return match ($count === 2 ? '=' : SyntaxHelper::getString($call->arguments[1]->value, $source)) {
            '=', '<=>' => self::NULL_CHECKS[$method][0] ?? null,
            '!=', '<>' => self::NULL_CHECKS[$method][1] ?? null,
            default => null,
        };
    }

    /**
     * A builder, a relation and a model can each have a method of their own under these names.
     *
     * @param list<string> $methods
     */
    private function isFromLaravel(NamedObjectType $receiver, ?NamedObjectType $model, array $methods): bool
    {
        if ($model === null) {
            return (
                is_a($receiver->name, QueryBuilder::class, allow_string: true)
                && FrameworkMethodHelper::areUntouched($receiver->name, ...$methods)
            );
        }

        if (is_a($receiver->name, Model::class, allow_string: true)) {
            foreach ($methods as $method) {
                if (method_exists($receiver->name, $method)) {
                    return false;
                }
            }
        }

        return (
            !FrameworkMethodHelper::isOverridden($receiver->name, ...$methods)
            && !FrameworkMethodHelper::isOverridden($this->builders->getBuilderClass($model->name), ...$methods)
        );
    }
}
