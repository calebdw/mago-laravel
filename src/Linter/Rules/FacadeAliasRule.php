<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter\Rules;

use CalebDW\MagoLaravel\Linter\RuleDefinitions;
use CalebDW\MagoLaravel\Support\ImportHelper;
use CalebDW\MagoLaravel\Support\RewriteHelper;
use Illuminate\Support\Facades\Facade;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use ReflectionClass;

use function array_filter;
use function array_key_exists;
use function array_unique;
use function array_values;
use function class_exists;
use function implode;
use function sort;
use function sprintf;
use function strcasecmp;
use function strtolower;

use const ARRAY_FILTER_USE_BOTH;
use const ARRAY_FILTER_USE_KEY;

/**
 * Turns `\DB::table()` into `DB::table()`, with a `use Illuminate\Support\Facades\DB;` at the top.
 */
final class FacadeAliasRule implements Rule
{
    /** @var array<string, string>|null */
    private ?array $aliases = null;

    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'facade-alias',
            'Import facades by their full name',
            'Use the class of a facade instead of its alias.',
            NodeKind::Program,
        );
    }

    /** All in one go, as the edits would otherwise be in each other's way. */
    public function lint(LintContext $context): void
    {
        $source = $context->file;
        $edits = [];
        $imports = [];
        $names = [];
        $first = null;
        foreach ($this->getMentioned($source) as $alias => $class) {
            $import = $this->findImport($alias, $source);
            $usages = ImportHelper::getUsages($alias, $source);
            if ($import === null && $usages === []) {
                continue;
            }

            $name = $import === null
                ? ImportHelper::findName($class, $source)
                : ImportHelper::getLocalName($import, $source);
            $names[] = $alias;
            $first ??= $import ?? $usages[0] ?? null;
            foreach ($usages as $usage) {
                if ($source->getText($usage) === $name) {
                    continue;
                }

                $edits[] = TextEdit::replace($usage->span, $name);
            }

            if ($import !== null) {
                $edits[] = $this->replaceImport($import, $class, $name, $source);
            }

            if ($import === null && $name === ImportHelper::getShortName($class)) {
                $imports[] = $class;
            }
        }

        $imports = $this->getMissing($imports, $source);
        if ($imports !== []) {
            $edits = [...$edits, ...ImportHelper::import($imports, $source)];
        }

        if ($first === null || $edits === []) {
            return;
        }

        $issue = RewriteHelper::attach(
            Issue::new(
                sprintf('This goes by the alias of a facade: `%s`.', implode('`, `', $names)),
                $first->span,
            )->withHelp('Import the class itself.'),
            $source,
            $edits,
            // An application may have given the alias to something else.
            Safety::PotentiallyUnsafe,
        );
        if ($issue !== null) {
            $context->report($issue);
        }
    }

    /**
     * Most files have none of them, and this is a quick way to tell.
     *
     * @return array<string, string>
     */
    private function getMentioned(SourceFile $source): array
    {
        $names = [];
        foreach ($source->getResolvedNames() as $name) {
            $names[strtolower($name->name)] = true;
        }

        return array_filter(
            $this->getAliases(),
            static fn(string $alias): bool => array_key_exists(strtolower($alias), $names),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @param list<string> $classes
     *
     * @return list<string>
     */
    private function getMissing(array $classes, SourceFile $source): array
    {
        $missing = array_values(array_filter(
            array_unique($classes),
            static fn(string $class): bool => !ImportHelper::isImported($class, $source),
        ));
        sort($missing);

        return $missing;
    }

    private function findImport(string $alias, SourceFile $source): ?Node
    {
        foreach (ImportHelper::getImports($source) as $import) {
            if (strcasecmp($source->getResolvedName($import)->name ?? '', $alias) === 0) {
                return $import;
            }
        }

        return null;
    }

    private function replaceImport(Node $import, string $class, string $name, SourceFile $source): TextEdit
    {
        $isAliased = $source->getFirstDescendant($import, NodeKind::UseItemAlias) !== null;
        $identifier = $source->getChildren($import)[0] ?? $import;

        return TextEdit::replace(
            $identifier->span,
            $isAliased || $name === ImportHelper::getShortName($class) ? $class : $class . ' as ' . $name,
        );
    }

    /**
     * Without those that are a class of their own, such as the one of the event extension.
     *
     * @return array<string, string>
     */
    private function getAliases(): array
    {
        if ($this->aliases !== null) {
            return $this->aliases;
        }

        /** @var array<string, class-string> $aliases */
        $aliases = Facade::defaultAliases()->all();

        return $this->aliases = array_filter(
            $aliases,
            static fn(string $class, string $alias): bool => (
                !class_exists($alias)
                || (new ReflectionClass($alias))->getName() === $class
            ),
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
