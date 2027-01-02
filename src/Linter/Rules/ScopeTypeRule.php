<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter\Rules;

use CalebDW\MagoLaravel\Linter\RuleDefinitions;
use CalebDW\MagoLaravel\Support\ClassSyntaxHelper;
use CalebDW\MagoLaravel\Support\DocBlockHelper;
use CalebDW\MagoLaravel\Support\SyntaxHelper;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function ltrim;
use function preg_match;

/**
 * Adds `@param Builder<$this> $query` to a scope, so its query knows which model it is for.
 */
final class ScopeTypeRule implements Rule
{
    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'scope-type',
            'Say which model a scope is for',
            'Add the model to the query of a scope, like `Builder<$this>`.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        $source = $context->file;
        foreach (SyntaxHelper::search($source, '/function\s+scope[A-Z]|\bScope\b/', NodeKind::Method) as $method) {
            $name = ClassSyntaxHelper::getName($method, $source);
            $parameter = $source->getFirstDescendant($method, NodeKind::FunctionLikeParameter);
            $hint = $parameter === null ? null : ClassSyntaxHelper::getChild($parameter, NodeKind::Hint, $source);
            $variable = $parameter === null
                ? null
                : ClassSyntaxHelper::getChild($parameter, NodeKind::DirectVariable, $source);
            if (
                $name === null
                || $hint === null
                || $variable === null
                || !$this->isBuilder($hint, $source)
                || !$this->isScope($method, $source->getText($name), $source)
                || DocBlockHelper::hasOther($method, $source)
            ) {
                continue;
            }

            $old = DocBlockHelper::getText($method, $source);
            $indent = DocBlockHelper::getIndent($method, $source);
            $class = $source->getText($hint);
            $text = DocBlockHelper::setParameter($old, $source->getText($variable), $class, '$this', $indent) ?? $old;
            $return = ClassSyntaxHelper::getReturnHint($method, $source);
            if ($return !== null && $this->isBuilder($return, $source)) {
                $text = DocBlockHelper::setReturn($text, $source->getText($return), '$this', $indent) ?? $text;
            }

            if ($text === $old) {
                continue;
            }

            $context->report(Issue::new('This does not say which model the query is for.', $name->span)->withHelp(
                "Use `{$class}<\$this>`.",
            )->withEdit(DocBlockHelper::createEdit($method, $text, $source)));
        }
    }

    private function isBuilder(Node $hint, SourceFile $source): bool
    {
        return ltrim($source->getResolvedName($hint)->name ?? '', characters: '\\') === Builder::class;
    }

    private function isScope(Node $method, string $name, SourceFile $source): bool
    {
        // A class that extends nothing is no model, whatever its methods are called.
        foreach ($source->getAncestors($method) as $class) {
            if (
                $class->kind === NodeKind::Class_
                && ClassSyntaxHelper::getChild($class, NodeKind::Extends, $source) === null
            ) {
                return false;
            }
        }

        if (preg_match('/^scope[A-Z]/', $name) === 1) {
            return true;
        }

        foreach ($source->getDescendants($method, NodeKind::Attribute) as $attribute) {
            if (ltrim($source->getResolvedName($attribute)->name ?? '', characters: '\\') === Scope::class) {
                return true;
            }
        }

        return false;
    }
}
