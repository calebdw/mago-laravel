<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Analyzer\Providers\ModelCallProvider;
use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\MacroHelper;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\SourceFile;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node as ParserNode;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use ReflectionMethod;

use function in_array;
use function is_a;
use function method_exists;
use function sprintf;
use function strtolower;

/**
 * Reports the calls a model forwards to a query builder.
 */
final class ReportForwardedModelCalls implements MethodCallAnalysisHook
{
    /** @param list<Rule> $rules */
    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly ModelBuilderHelper $builders,
        private readonly MacroHelper $macros,
        private readonly array $rules,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::allMethods(Model::class), MethodTarget::allMethods(ModelCallProvider::QUERIES)];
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
        $rule = $call->isStaticMethod() ? Rule::ModelStaticForwardingToBuilder : Rule::ModelForwardingToBuilder;
        $method = $call->getName($context->source);
        if ($method === null || !in_array($rule, $this->rules, strict: true)) {
            return;
        }

        foreach ($this->getReceivers($call, $context) as $receiver) {
            if (
                !is_a($receiver->name, Model::class, allow_string: true)
                || !$this->isForwarded($receiver, $method, $rule, $context)
            ) {
                continue;
            }

            $this->report($context, $call, $rule, $method);

            return;
        }
    }

    private function report(NodeAnalysisContext $context, CallExpression $call, Rule $rule, string $method): void
    {
        $help = $rule === Rule::ModelStaticForwardingToBuilder
            ? sprintf('Start the query yourself: `::query()->%s()`.', $method)
            : sprintf('This ignores the model at hand. Use `::query()->%1$s()` or `->newQuery()->%1$s()`.', $method);

        $context->report(
            Level::Error,
            $rule->value,
            Issue::new(
                sprintf('`%s()` starts a new query, as the model forwards it to a builder.', $method),
                ($call->member ?? $context->node)->span,
            )->withHelp($help),
        );
    }

    /** @return list<NamedObjectType> */
    private function getReceivers(CallExpression $call, NodeAnalysisContext $context): array
    {
        // Mago has no type for the class name in front of a static call.
        if ($context->receiverType === null) {
            $class = $call->receiver === null ? null : $this->getClassName($call->receiver, $context->source);

            return $class === null ? [] : [$class];
        }

        $receivers = [];
        foreach ($context->receiverType->atomicTypes as $type) {
            if (!$type instanceof NamedObjectType) {
                continue;
            }

            $receivers[] = $type;
        }

        return $receivers;
    }

    private function getClassName(Node $receiver, SourceFile $source): ?NamedObjectType
    {
        if (!in_array(strtolower($source->getText($receiver)), ['self', 'static'], strict: true)) {
            $name = $source->getResolvedName($receiver)?->name;

            return $name === null ? null : $this->createModelType($name, isThis: false);
        }

        $statements = (new NodeTraverser(new NameResolver()))->traverse((new ParserFactory())
            ->createForNewestSupportedVersion()
            ->parse($source->contents, new Collecting()) ?? []);
        $class = (new NodeFinder())->findFirst(
            $statements,
            static fn(ParserNode $node): bool => (
                $node instanceof Class_
                && $node->namespacedName !== null
                && $node->getStartFilePos() <= $receiver->span->start
                && $node->getEndFilePos() >= $receiver->span->start
            ),
        );

        return $class instanceof Class_ && $class->namespacedName !== null
            ? $this->createModelType($class->namespacedName->toString(), isThis: true)
            : null;
    }

    private function isForwarded(NamedObjectType $model, string $method, Rule $rule, NodeAnalysisContext $context): bool
    {
        // A static method, yet calling it on a model starts a query for all of them.
        if ($method === 'with') {
            return $rule === Rule::ModelForwardingToBuilder;
        }

        $name = strtolower($method);
        if (method_exists($model->name, $method)) {
            return (
                !$model->isThis
                && !ReflectionMethod::createFromMethodName($model->name . '::' . $method)->isPublic()
                && $this->calls->findScope($model, $name, Type::fromAtomic($model), $context->codebase) !== null
            );
        }

        $builder = $this->builders->getBuilderClass($model->name);

        return (
            method_exists($builder, $method)
            || method_exists(QueryBuilder::class, $method)
            || $this->macros->find($builder, $name) !== null
            || $this->calls->find($model, $name, $context->codebase) !== null
        );
    }

    private function createModelType(string $name, bool $isThis): NamedObjectType
    {
        return new NamedObjectType(
            $name,
            parameters: null,
            variances: null,
            static: false,
            isThis: $isThis,
            intersections: null,
            remappedParameters: false,
        );
    }
}
