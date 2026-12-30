<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;
use Mago\Sdk\Reporting\AnnotationKind;
use ReflectionMethod;
use ReflectionNamedType;

use function array_pop;
use function is_a;
use function is_subclass_of;
use function method_exists;
use function preg_match;
use function preg_match_all;
use function substr;

/**
 * Allows accessors and scopes that nothing calls by name, as Laravel calls them.
 */
final class UnusedModelMethodFilter implements IssueFilterHook
{
    public function getCodes(): array
    {
        return ['unused-method'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $matches = [];
        $class = $this->getClass($context);
        if (
            $class === null
            || preg_match('/`(\w+)\(\)`/', $context->issue->message, $matches) !== 1
            || !is_subclass_of($class, Model::class)
            || !method_exists($class, $matches[1])
        ) {
            return IssueFilterDecision::Keep;
        }

        return $this->isCalledByLaravel(new ReflectionMethod($class, $matches[1]))
            ? IssueFilterDecision::Remove
            : IssueFilterDecision::Keep;
    }

    private function isCalledByLaravel(ReflectionMethod $method): bool
    {
        // Laravel calls these from the model's parent, which cannot see private methods.
        if ($method->isPrivate()) {
            return false;
        }

        $type = $method->getReturnType();

        return (
            $type instanceof ReflectionNamedType
            && is_a($type->getName(), Attribute::class, allow_string: true)
            || preg_match('/^(?:scope[^a-z]\w*|[gs]et\w+Attribute)$/', $method->getName()) === 1
            || $method->getAttributes(Scope::class) !== []
        );
    }

    /** The class that was last opened before the method. */
    private function getClass(IssueFilterContext $context): ?string
    {
        $start = null;
        foreach ($context->issue->annotations as $annotation) {
            $start = $annotation->kind === AnnotationKind::Primary ? $annotation->span->start : $start;
        }

        $classes = [];
        $namespace = [];
        preg_match_all('/^[\w \t]*\bclass\s+(\w+)/m', substr($context->contents, offset: 0, length: $start), $classes);
        preg_match('/^\s*namespace\s+([\w\\\\]+)/m', $context->contents, $namespace);
        $class = array_pop($classes[1]);

        return $class === null ? null : ($namespace[1] ?? '') . '\\' . $class;
    }
}
