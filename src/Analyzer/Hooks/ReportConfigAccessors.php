<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\Application;
use CalebDW\MagoLaravel\Support\LiteralHelper;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Config;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;

use function array_keys;
use function get_debug_type;
use function sprintf;
use function strtolower;

/**
 * Reports `Config::string('app.debug')`, which throws as that is a boolean.
 */
final class ReportConfigAccessors implements MethodCallAnalysisHook
{
    /** What each method wants, by the name PHP has for it. */
    private const TYPES = [
        'string' => 'string',
        'integer' => 'int',
        'float' => 'float',
        'boolean' => 'bool',
        'array' => 'array',
        'collection' => 'array',
    ];

    public function __construct(
        private readonly Application $application,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([Config::class, Repository::class] as $class) {
            foreach (array_keys(self::TYPES) as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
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
        $argument = $call->getArgument(0, 'key');
        $method = strtolower((string) $call->getName($context->source));
        $expected = self::TYPES[$method] ?? null;
        if ($argument === null || $argument->unpacked || $expected === null) {
            return;
        }

        foreach (LiteralHelper::getStrings($context->argumentTypes[$argument->index] ?? null) as $key) {
            $actual = get_debug_type($this->application->config($key));
            // There is no telling a key that is null from one that is missing.
            if ($actual === 'null' || $actual === $expected) {
                continue;
            }

            $context->report(
                Level::Error,
                Rule::ConfigAccessor->value,
                Issue::new(
                    sprintf('`%s()` throws here, as `%s` is `%s`.', $method, $key, $actual),
                    $argument->value->span,
                ),
            );
        }
    }
}
