<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter\Rules;

use CalebDW\MagoLaravel\Linter\RuleDefinitions;
use CalebDW\MagoLaravel\Support\ClassSyntaxHelper;
use CalebDW\MagoLaravel\Support\ImportHelper;
use CalebDW\MagoLaravel\Support\RewriteHelper;
use CalebDW\MagoLaravel\Support\SyntaxHelper;
use Illuminate\Database\Migrations\Migration;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function count;
use function in_array;
use function preg_match;
use function substr;

/**
 * Turns `class CreatePosts extends Migration {}` into `return new class extends Migration {};`.
 */
final class AnonymousMigrationRule implements Rule
{
    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'anonymous-migration',
            'Use anonymous classes for migrations',
            'Return an anonymous class from a migration, so that its name cannot clash with another.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        $source = $context->file;
        $classes = SyntaxHelper::search($source, '/\bMigration\b/', NodeKind::Class_);
        $class = $classes[0] ?? null;
        $name = $class === null ? null : ClassSyntaxHelper::getName($class, $source);
        if (
            $class === null
            || $name === null
            || count($classes) !== 1
            || ClassSyntaxHelper::getParent($class, $source) !== Migration::class
            || !$this->isOnItsOwn($class, $source)
            || $this->isMentioned($name, $source)
        ) {
            return;
        }

        $issue = RewriteHelper::attach(
            Issue::new('This migration has a name that nothing needs.', $name->span)->withHelp(
                'Return an anonymous class.',
            ),
            $source,
            [
                TextEdit::replace(new Span($class->span->start, $name->span->end), 'return new class'),
                TextEdit::insert($class->span->end, ';'),
            ],
            // Another file could still ask for it by name.
            Safety::PotentiallyUnsafe,
        );
        if ($issue !== null) {
            $context->report($issue);
        }
    }

    /** Whether it is the last thing in a file without a namespace, and has nothing in front of its name to lose. */
    private function isOnItsOwn(Node $class, SourceFile $source): bool
    {
        $before = $source->getText(new Span($class->span->start, $class->span->end));
        $after = substr($source->contents, $class->span->end);
        $statement = $source->getParent($class);

        return (
            $source->getNodes(NodeKind::Namespace_) === []
            && $statement !== null
            && in_array($source->getParent($statement)?->kind, [NodeKind::Program], strict: true)
            && preg_match('/^(?:final\s+)?class\s/i', $before) === 1
            && preg_match('/^\s*(?:\?>\s*)?$/D', $after) === 1
        );
    }

    private function isMentioned(Node $name, SourceFile $source): bool
    {
        return ImportHelper::getUsages($source->getText($name), $source) !== [];
    }
}
