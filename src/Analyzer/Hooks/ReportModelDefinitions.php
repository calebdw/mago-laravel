<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\MissingRelationHelper;
use CalebDW\MagoLaravel\Support\ModelHelper;
use CalebDW\MagoLaravel\Support\ModelPropertyHelper;
use CalebDW\MagoLaravel\Support\RelationNameHelper;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\ClassLikeAnalysisHook;
use Mago\Sdk\Analyzer\ClassLikeTarget;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\NodeKind;
use ReflectionProperty;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function sprintf;
use function trim;

/**
 * Reports names in `$with`, `$withCount` and `$appends` that the model does not have.
 */
final class ReportModelDefinitions implements ClassLikeAnalysisHook
{
    /** @param list<Rule> $rules */
    public function __construct(
        private readonly ModelHelper $models,
        private readonly ModelPropertyHelper $properties,
        private readonly MissingRelationHelper $relations,
        private readonly array $rules,
    ) {}

    public function getTargets(): array
    {
        return [ClassLikeTarget::descendantsOf(Model::class)];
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
        $name = $context->source->getFirstDescendant($context->node, NodeKind::LocalIdentifier);
        $class = $name === null ? null : $context->source->getResolvedName($name)?->name;
        $model = $class === null ? null : $this->models->getModelInstance($class);
        if ($name === null || $model === null) {
            return;
        }

        if (in_array(Rule::RelationExistence, $this->rules, strict: true)) {
            $this->checkRelations($context, $model, $name->span);
        }

        if (in_array(Rule::ModelAppends, $this->rules, strict: true)) {
            $this->checkAppends($context, $model, $name->span);
        }
    }

    private function checkRelations(NodeAnalysisContext $context, Model $model, Span $fallback): void
    {
        $type = $this->createType($model::class);
        foreach (['with', 'withCount'] as $property) {
            foreach ($this->read($model, $property) as $entry) {
                $missing = $this->relations->find($type, RelationNameHelper::clean($entry), $context->codebase);
                if ($missing === null) {
                    continue;
                }

                $context->report(
                    Level::Error,
                    Rule::RelationExistence->value,
                    Issue::new(
                        sprintf('There is no relation `%s` on `%s`.', $missing->relation, $missing->model),
                        $this->locate($context, $property, $entry) ?? $fallback,
                    ),
                );
            }
        }
    }

    private function checkAppends(NodeAnalysisContext $context, Model $model, Span $fallback): void
    {
        foreach ($this->read($model, 'appends') as $entry) {
            $isColumn = $this->properties->getColumn($model::class, $entry, $context->codebase) !== null;
            $isKnown =
                $model->hasCast($entry)
                || $this->properties->getAccessor($model::class, $entry, $context->codebase) !== null;
            if ($isKnown && !$isColumn) {
                continue;
            }

            $context->report(
                Level::Error,
                Rule::ModelAppends->value,
                Issue::new(
                    $isColumn
                        ? sprintf('`%s` is a column, so it is there without `$appends`.', $entry)
                        : sprintf('There is no accessor for `%s`.', $entry),
                    $this->locate($context, 'appends', $entry) ?? $fallback,
                ),
            );
        }
    }

    /** @return list<string> */
    private function read(Model $model, string $property): array
    {
        /** @var mixed $value */
        $value = (new ReflectionProperty($model, $property))->getValue($model);
        if (!is_array($value)) {
            return [];
        }

        $names = array_map(
            static fn(int|string $key, mixed $entry): mixed => is_string($key) ? $key : $entry,
            array_keys($value),
            $value,
        );

        return array_values(array_filter($names, is_string(...)));
    }

    /** Finds where the model says so. Nowhere, when that is a parent or a trait. */
    private function locate(NodeAnalysisContext $context, string $property, string $entry): ?Span
    {
        $source = $context->source;
        foreach ([NodeKind::PlainProperty, NodeKind::Attribute] as $kind) {
            foreach ($source->getDescendants($context->node, $kind) as $node) {
                if (preg_match('/\$' . $property . '\b|^' . $property . '\b/i', $source->getText($node)) !== 1) {
                    continue;
                }

                foreach ($source->getDescendants($node, NodeKind::LiteralString) as $literal) {
                    if (trim($source->getText($literal), characters: '\'"') === $entry) {
                        return $literal->span;
                    }
                }
            }
        }

        return null;
    }

    private function createType(string $class): NamedObjectType
    {
        return new NamedObjectType(
            $class,
            parameters: null,
            variances: null,
            static: false,
            isThis: false,
            intersections: null,
            remappedParameters: false,
        );
    }
}
