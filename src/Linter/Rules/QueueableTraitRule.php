<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter\Rules;

use CalebDW\MagoLaravel\Linter\RuleDefinitions;
use CalebDW\MagoLaravel\Support\ClassSyntaxHelper;
use CalebDW\MagoLaravel\Support\ImportHelper;
use CalebDW\MagoLaravel\Support\RewriteHelper;
use CalebDW\MagoLaravel\Support\SyntaxHelper;
use Illuminate\Bus\Queueable as BusQueueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function array_diff;
use function array_filter;
use function array_values;
use function count;
use function implode;
use function in_array;
use function ltrim;
use function preg_match;
use function preg_quote;
use function str_contains;

/**
 * Turns the four traits of a job into the one that has them all, `Illuminate\Foundation\Queue\Queueable`.
 */
final class QueueableTraitRule implements Rule
{
    private const array TRAITS = [
        BusQueueable::class,
        Dispatchable::class,
        InteractsWithQueue::class,
        SerializesModels::class,
    ];

    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'queueable-trait',
            'Use the Queueable trait for jobs',
            'Use `Illuminate\Foundation\Queue\Queueable` instead of the four traits it is made of.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        $source = $context->file;
        foreach (SyntaxHelper::search($source, '/\bSerializesModels\b/', NodeKind::Class_) as $class) {
            $this->check($class, $context);
        }
    }

    private function check(Node $class, LintContext $context): void
    {
        $source = $context->file;
        $uses = ClassSyntaxHelper::getMembers($class, NodeKind::TraitUse, $source);
        $traits = [];
        foreach ($uses as $use) {
            // Something like `{ foo as bar; }` may be about one of these.
            if (str_contains($source->getText($use), '{')) {
                return;
            }

            foreach ($this->getNames($use, $source) as $name) {
                $traits[] = $this->resolve($name, $source);
            }
        }

        if (array_diff(self::TRAITS, $traits) !== [] || ImportHelper::isImported(Queueable::class, $source)) {
            return;
        }

        $import = $this->findImport(BusQueueable::class, $source);
        if ($import !== null && count(ImportHelper::getUsages(BusQueueable::class, $source)) !== 1) {
            return;
        }

        $issue = RewriteHelper::attach(
            Issue::new('There is one trait for all of this.', $uses[0]->span)->withHelp(
                'Use `Illuminate\Foundation\Queue\Queueable`.',
            ),
            $source,
            [
                ...$this->replaceTraits(
                    $uses,
                    $import === null ? '\\' . Queueable::class : ImportHelper::getLocalName($import, $source),
                    $source,
                ),
                ...$this->replaceImports($import, $source),
            ],
        );
        if ($issue !== null) {
            $context->report($issue);
        }
    }

    /**
     * @param list<Node> $uses
     *
     * @return list<TextEdit>
     */
    private function replaceTraits(array $uses, string $queueable, SourceFile $source): array
    {
        $edits = [];
        $isAdded = false;
        foreach ($uses as $use) {
            $names = $this->getNames($use, $source);
            $kept = [];
            foreach ($names as $name) {
                $isReplaced = in_array($this->resolve($name, $source), self::TRAITS, strict: true);
                if (!$isReplaced || !$isAdded) {
                    $kept[] = $isReplaced ? $queueable : $source->getText($name);
                }

                $isAdded = $isAdded || $isReplaced;
            }

            $text = 'use ' . implode(', ', $kept) . ';';
            if ($kept === []) {
                $edits[] = TextEdit::delete(ClassSyntaxHelper::getLines($use->span, $source));
            }

            if ($kept !== [] && (count($kept) !== count($names) || str_contains($text, 'use ' . $queueable))) {
                $edits[] = TextEdit::replace($use->span, $text);
            }
        }

        return $edits;
    }

    /**
     * Gives the import of the old `Queueable` to the new one, and drops those that are of no use anymore.
     *
     * @return list<TextEdit>
     */
    private function replaceImports(?Node $import, SourceFile $source): array
    {
        $name = $import === null ? null : $source->getChildren($import)[0] ?? null;
        $edits = $name === null ? [] : [TextEdit::replace($name->span, Queueable::class)];
        foreach (self::TRAITS as $trait) {
            $import = $trait === BusQueueable::class ? null : $this->findImport($trait, $source);
            $sequence = $import === null ? null : $source->getParent($import);
            $statement = $source->getAncestors($import ?? $source->getNode(0))[2] ?? null;
            if (
                $import === null
                || $sequence === null
                || $statement?->kind !== NodeKind::Use
                || count($source->getChildren($sequence)) !== 1
                || count(ImportHelper::getUsages($trait, $source)) !== 1
                || $this->isInComment(ImportHelper::getLocalName($import, $source), $source)
            ) {
                continue;
            }

            $edits[] = TextEdit::delete(ClassSyntaxHelper::getLines($statement->span, $source));
        }

        return $edits;
    }

    private function isInComment(string $name, SourceFile $source): bool
    {
        foreach ($source->getTrivia() as $comment) {
            if (preg_match('/\b' . preg_quote($name, delimiter: '/') . '\b/', $source->getText($comment->span)) === 1) {
                return true;
            }
        }

        return false;
    }

    private function findImport(string $class, SourceFile $source): ?Node
    {
        foreach (ImportHelper::getImports($source) as $import) {
            if (($source->getResolvedName($import)->name ?? '') === $class) {
                return $import;
            }
        }

        return null;
    }

    private function resolve(Node $name, SourceFile $source): string
    {
        return ltrim($source->getResolvedName($name)->name ?? '', characters: '\\');
    }

    /** @return list<Node> */
    private function getNames(Node $use, SourceFile $source): array
    {
        return array_values(array_filter(
            $source->getChildren($use),
            static fn(Node $child): bool => $child->kind === NodeKind::Identifier,
        ));
    }
}
