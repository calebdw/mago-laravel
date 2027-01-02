<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use CalebDW\MagoLaravel\Support\TraitMemberHelper;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;
use Mago\Sdk\Reporting\Annotation;
use Mago\Sdk\Reporting\AnnotationKind;
use Mago\Sdk\Reporting\ReportedIssue;

use function class_exists;
use function interface_exists;
use function preg_match;
use function preg_match_all;
use function substr;

/**
 * Allows a trait to use what every class that uses it has.
 */
final class TraitMemberFilter implements IssueFilterHook
{
    public function __construct(
        private readonly TraitMemberHelper $members,
    ) {}

    public function getCodes(): array
    {
        return [
            'invalid-return-statement',
            'invalid-template-parameter',
            'missing-magic-method',
            'never-return',
            'no-value',
            'non-existent-class-constant',
            'non-existent-method',
            'non-existent-property',
        ];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $issue = $context->issue;
        $codebase = $context->codebase;
        $isKnown = match ($issue->code) {
            'invalid-return-statement' => $this->isRelationKnown($issue, $codebase),
            'invalid-template-parameter' => $this->isBoundKnown($issue, $codebase),
            'missing-magic-method' => $this->isMagicKnown($issue, $codebase),
            'never-return', 'no-value', 'non-existent-class-constant' => $this->isConstantKnown($context),
            'non-existent-method' => $this->isMethodKnown($issue, $codebase),
            default => $this->isPropertyKnown($issue, $codebase),
        };

        return $isKnown ? IssueFilterDecision::Remove : IssueFilterDecision::Keep;
    }

    private function isMethodKnown(ReportedIssue $issue, Codebase $codebase): bool
    {
        $matches = [];

        return (
            preg_match('/^Method `(\w+)` does not exist on type `([\w\\\\]+)/', $issue->message, $matches) === 1
            && $codebase->traitExists($matches[2])
            && $this->members->hasMethod($matches[2], $matches[1], $codebase)
        );
    }

    private function isPropertyKnown(ReportedIssue $issue, Codebase $codebase): bool
    {
        $matches = [];

        return (
            preg_match('/roperty `\$(\w+)` does not exist on trait `([\w\\\\]+)/', $issue->message, $matches) === 1
            && $this->members->hasProperty($matches[2], $matches[1], $codebase)
        );
    }

    private function isMagicKnown(ReportedIssue $issue, Codebase $codebase): bool
    {
        $matches = [];

        return (
            preg_match('/^The class `([\w\\\\]+).*missing a `(__\w+)`/', $issue->notes[0] ?? '', $matches) === 1
            && $codebase->traitExists($matches[1])
            && $this->members->hasMethod($matches[1], $matches[2], $codebase)
        );
    }

    private function isBoundKnown(ReportedIssue $issue, Codebase $codebase): bool
    {
        $matches = [];

        return (
            preg_match(
                '/^Type `([\w\\\\]+)(?:<.*>)?(?:&[\w\\\\]+)*&static` is not compatible with `([\w\\\\]+)/',
                $this->getPrimary($issue)->message ?? '',
                $matches,
            ) === 1
            && $codebase->traitExists($matches[1])
            && (class_exists($matches[2]) || interface_exists($matches[2]))
            && $this->members->extends($matches[1], $matches[2], $codebase)
        );
    }

    /** A relation of `$this`, returned as a plain `HasMany`, which is one of any model. */
    private function isRelationKnown(ReportedIssue $issue, Codebase $codebase): bool
    {
        $matches = [];

        return (
            preg_match(
                '/expected `([\w\\\\]+)<Illuminate\\\\Database\\\\Eloquent\\\\Model, Illuminate\\\\Database\\\\Eloquent\\\\Model\b.*, but found `\1<.*?, ([\w\\\\]+)&static/',
                $issue->message,
                $matches,
            ) === 1
            && $codebase->traitExists($matches[2])
            && $this->members->extends($matches[2], Model::class, $codebase)
        );
    }

    private function isConstantKnown(IssueFilterContext $context): bool
    {
        // A constant that Mago does not find has the type `never`, which it reports as well.
        $span = $this->getPrimary($context->issue)?->span;
        $code = $span === null ? '' : substr($context->contents, $span->start, length: $span->end - $span->start);
        $before = $span === null ? '' : substr($context->contents, offset: 0, length: $span->end);
        $matches = [];
        if (
            preg_match('/^(?:return\s+)?(?:self|static)::([A-Z]\w*);?$/', $code, $matches) !== 1
            && preg_match('/\b(?:self|static)::([A-Z]\w*)$/', $before, $matches) !== 1
        ) {
            return false;
        }

        $trait = $this->getTrait($context->contents);

        return $trait !== null && $this->members->hasConstant($trait, $matches[1], $context->codebase);
    }

    private function getPrimary(ReportedIssue $issue): ?Annotation
    {
        foreach ($issue->annotations as $annotation) {
            if ($annotation->kind === AnnotationKind::Primary) {
                return $annotation;
            }
        }

        return null;
    }

    /** The trait of a file that has nothing else. */
    private function getTrait(string $contents): ?string
    {
        $declarations = [];
        $namespace = [];
        preg_match_all('/^[\w \t]*\b(class|interface|trait|enum)[ \t]+(\w+)/m', $contents, $declarations);
        preg_match('/^\s*namespace\s+([\w\\\\]+)/m', $contents, $namespace);

        return $declarations[1] === ['trait'] ? ($namespace[1] ?? '') . '\\' . $declarations[2][0] : null;
    }
}
