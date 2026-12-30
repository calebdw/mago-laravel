<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Analyzer\Providers\ModelCallProvider;
use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\CallReceiverHelper;
use CalebDW\MagoLaravel\Support\LiteralHelper;
use CalebDW\MagoLaravel\Support\MissingRelation;
use CalebDW\MagoLaravel\Support\MissingRelationHelper;
use CalebDW\MagoLaravel\Support\RelationNameHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallArgument;
use Mago\Sdk\Syntax\CallExpression;

use function in_array;
use function is_a;
use function preg_match;
use function preg_replace;
use function sprintf;
use function str_starts_with;
use function strtolower;

/**
 * Reports relations that are not there, as in `User::with('psots')`.
 */
final class ReportMissingRelations implements MethodCallAnalysisHook
{
    /** The methods that take more relations as more arguments. */
    private const VARIADIC = ['with', 'withcount', 'load', 'loadmissing', 'loadcount'];

    private const METHODS = [
        'withAggregate',
        'withCount',
        'withMax',
        'withMin',
        'withSum',
        'withAvg',
        'withExists',
        'loadAggregate',
        'loadCount',
        'loadMax',
        'loadMin',
        'loadSum',
        'loadAvg',
        'loadExists',
        'with',
        'withOnly',
        'load',
        'loadMissing',
        'has',
        'orHas',
        'doesntHave',
        'orDoesntHave',
        'whereHas',
        'withWhereHas',
        'orWhereHas',
        'whereDoesntHave',
        'orWhereDoesntHave',
        'whereRelation',
        'orWhereRelation',
        'withWhereRelation',
        'whereDoesntHaveRelation',
        'orWhereDoesntHaveRelation',
        'hasMorph',
        'orHasMorph',
        'doesntHaveMorph',
        'orDoesntHaveMorph',
        'whereHasMorph',
        'orWhereHasMorph',
        'whereDoesntHaveMorph',
        'orWhereDoesntHaveMorph',
        'whereMorphRelation',
        'orWhereMorphRelation',
        'whereMorphDoesntHaveRelation',
        'orWhereMorphDoesntHaveRelation',
    ];

    public function __construct(
        private readonly CallReceiverHelper $receivers,
        private readonly BuilderCallHelper $calls,
        private readonly MissingRelationHelper $relations,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([Model::class, Builder::class, Relation::class, ModelCallProvider::QUERIES] as $class) {
            foreach (self::METHODS as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        foreach (self::METHODS as $method) {
            if (!str_starts_with($method, 'load')) {
                continue;
            }

            $targets[] = MethodTarget::exact(Collection::class, $method);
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
        $method = strtolower((string) $call->getName($context->source));
        $models = $this->getModels($call, $context);

        foreach ($this->getArguments($call, $method, $context) as $argument) {
            foreach (RelationNameHelper::read($context->argumentTypes[$argument->index] ?? null) as $path) {
                // `withCount('posts as total')` gives the result a name.
                if (preg_match('/(?:aggregate|count|max|min|sum|avg|exists)$/', $method) === 1) {
                    $path = (string) preg_replace('/\s+as\s.*$/i', replacement: '', subject: $path);
                }

                foreach ($models as $model) {
                    $missing = $this->relations->find($model, $path, $context->codebase);
                    if ($missing === null) {
                        continue;
                    }

                    $this->report($context, $missing, $argument);
                }
            }
        }
    }

    private function report(NodeAnalysisContext $context, MissingRelation $missing, CallArgument $argument): void
    {
        $context->report(
            Level::Error,
            Rule::RelationExistence->value,
            Issue::new(
                sprintf('There is no relation `%s` on `%s`.', $missing->relation, $missing->model),
                $argument->value->span,
            ),
        );
    }

    /** @return list<NamedObjectType> */
    private function getModels(CallExpression $call, NodeAnalysisContext $context): array
    {
        $models = [];
        foreach ($this->receivers->get($call, $context) as $receiver) {
            $model = is_a($receiver->name, Collection::class, allow_string: true)
                ? $receiver->parameters[1]->atomicTypes[0] ?? null
                : $this->calls->getModel($receiver, $context->codebase);
            if (!$model instanceof NamedObjectType) {
                continue;
            }

            $models[] = $model;
        }

        return $models;
    }

    /** @return list<CallArgument> */
    private function getArguments(CallExpression $call, string $method, NodeAnalysisContext $context): array
    {
        $first = $call->getArgument(0, 'relations', 'relation');
        if ($first === null || $first->unpacked) {
            return [];
        }

        $isList =
            in_array($method, self::VARIADIC, strict: true)
            && LiteralHelper::getStrings($context->argumentTypes[$first->index] ?? null) !== [];

        return $isList ? $call->arguments : [$first];
    }
}
