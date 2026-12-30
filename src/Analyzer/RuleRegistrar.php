<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer;

use CalebDW\MagoLaravel\Rule;
use Mago\Sdk\Analyzer\ClassLikeAnalysisHook;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\NodeAnalysisHook;
use Mago\Sdk\Analyzer\PluginRegistry;

use function array_uintersect;

/**
 * Registers a hook when any of its rules is on, as an idle hook still costs time.
 */
final class RuleRegistrar
{
    /** @param list<Rule> $rules */
    public function __construct(
        private readonly PluginRegistry $registry,
        private readonly array $rules,
    ) {}

    public function register(ClassLikeAnalysisHook|MethodCallAnalysisHook|NodeAnalysisHook $hook, Rule ...$rules): void
    {
        if (
            array_uintersect($rules, $this->rules, static fn(Rule $a, Rule $b): int => $a->value <=> $b->value) === []
        ) {
            return;
        }

        match (true) {
            $hook instanceof ClassLikeAnalysisHook => $this->registry->registerClassLikeAnalysisHook($hook),
            $hook instanceof MethodCallAnalysisHook => $this->registry->registerMethodCallAnalysisHook($hook),
            $hook instanceof NodeAnalysisHook => $this->registry->registerNodeAnalysisHook($hook),
        };
    }
}
