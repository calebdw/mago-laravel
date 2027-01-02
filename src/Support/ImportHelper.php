<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function array_filter;
use function array_values;
use function count;
use function in_array;
use function ltrim;
use function preg_match;
use function strcasecmp;
use function strrpos;
use function strtolower;
use function substr;

/**
 * Works with the `use` statements of a file, and finds the name a class goes by in it.
 */
final class ImportHelper
{
    private const array CLASS_LIKES = [NodeKind::Class_, NodeKind::Interface, NodeKind::Trait, NodeKind::Enum];

    private const array NOT_CLASSES = [
        NodeKind::ConstantAccess,
        NodeKind::MixedUseItemList,
        NodeKind::Namespace_,
        NodeKind::TypedUseItemList,
        NodeKind::UseItem,
    ];

    /**
     * The names a file imports one by one, so without the ones in `use Foo\{Bar, Baz}`.
     *
     * @return list<Node>
     */
    public static function getImports(SourceFile $source): array
    {
        return array_values(array_filter(
            $source->getNodes(NodeKind::UseItem),
            static fn(Node $item): bool => $source->getParent($item)?->kind === NodeKind::UseItemSequence,
        ));
    }

    /** What an imported class is called in this file. */
    public static function getLocalName(Node $import, SourceFile $source): string
    {
        $alias = $source->getFirstDescendant($import, NodeKind::UseItemAlias);
        $alias = $alias === null ? null : $source->getChildren($alias)[1] ?? null;

        return $alias === null
            ? self::getShortName($source->getResolvedName($import)->name ?? '')
            : $source->getText($alias);
    }

    public static function getShortName(string $class): string
    {
        $separator = strrpos($class, needle: '\\');

        return $separator === false ? $class : substr($class, offset: $separator + 1);
    }

    /**
     * The places where a class is used, apart from the import itself.
     *
     * @return list<Node>
     */
    public static function getUsages(string $class, SourceFile $source): array
    {
        return array_values(array_filter(
            $source->getNodes(NodeKind::Identifier),
            static fn(Node $name): bool => (
                strcasecmp(ltrim($source->getResolvedName($name)->name ?? '', characters: '\\'), $class) === 0
                && self::isClassName($name, $source)
            ),
        ));
    }

    /** The name to use for a class, given that it may have to be imported first. */
    public static function findName(string $class, SourceFile $source): string
    {
        $import = self::findImport($class, $source);
        if ($import !== null) {
            return self::getLocalName($import, $source);
        }

        $short = self::getShortName($class);
        foreach ($source->getNodes(NodeKind::UseItem) as $import) {
            if (strcasecmp(self::getLocalName($import, $source), $short) === 0) {
                return '\\' . $class;
            }
        }

        return count($source->getNodes(NodeKind::Namespace_)) > 1
        || self::getImportStatements($source) === []
        || self::isTaken($short, $source)
            ? '\\' . $class
            : $short;
    }

    /** The name to use for a class when nothing is to be imported, as in a docblock. */
    public static function getReference(string $class, SourceFile $source): string
    {
        $import = self::findImport($class, $source);

        return $import === null ? '\\' . $class : self::getLocalName($import, $source);
    }

    public static function isImported(string $class, SourceFile $source): bool
    {
        return self::findImport($class, $source) !== null;
    }

    private static function findImport(string $class, SourceFile $source): ?Node
    {
        foreach ($source->getNodes(NodeKind::UseItem) as $import) {
            if (strcasecmp(ltrim($source->getResolvedName($import)->name ?? '', characters: '\\'), $class) === 0) {
                return $import;
            }
        }

        return null;
    }

    /**
     * Puts the classes among the `use` statements that are there, each before the first one that sorts after it.
     *
     * @param non-empty-list<string> $classes In alphabetical order.
     *
     * @return list<TextEdit>
     */
    public static function import(array $classes, SourceFile $source): array
    {
        $texts = [];
        $statements = self::getImportStatements($source);
        foreach ($classes as $class) {
            $offset = null;
            foreach ($statements as $statement) {
                $name = $source->getFirstDescendant($statement, NodeKind::Identifier);
                if ($name !== null && strcasecmp($source->getText($name), $class) > 0) {
                    $offset = $statement->span->start;
                    break;
                }
            }

            if ($offset === null) {
                $offset = $statements[count($statements) - 1]->span->end ?? 0;
                $texts[$offset] = ($texts[$offset] ?? '') . "\nuse {$class};";
                continue;
            }

            $texts[$offset] = ($texts[$offset] ?? '') . "use {$class};\n";
        }

        $edits = [];
        foreach ($texts as $offset => $text) {
            $edits[] = TextEdit::insert($offset, $text);
        }

        return $edits;
    }

    /** @return list<Node> */
    private static function getImportStatements(SourceFile $source): array
    {
        return array_values(array_filter(
            $source->getNodes(NodeKind::Use),
            static fn(Node $use): bool => (
                preg_match('/^use\s+(?!(?:function|const)\s)/i', $source->getText($use)) === 1
            ),
        ));
    }

    /** Whether the bare name already means a class of this namespace. */
    private static function isTaken(string $short, SourceFile $source): bool
    {
        foreach (self::CLASS_LIKES as $kind) {
            foreach ($source->getNodes($kind) as $class) {
                foreach ($source->getChildren($class) as $child) {
                    if (
                        $child->kind === NodeKind::LocalIdentifier
                        && strcasecmp($source->getText($child), $short) === 0
                    ) {
                        return true;
                    }
                }
            }
        }

        foreach ($source->getNodes(NodeKind::Identifier) as $name) {
            $resolved = $source->getResolvedName($name);
            if (
                strtolower($source->getText($name)) === strtolower($short)
                && $resolved !== null
                && strcasecmp($resolved->name, $short) !== 0
                && self::isClassName($name, $source)
            ) {
                return true;
            }
        }

        return false;
    }

    private static function isClassName(Node $name, SourceFile $source): bool
    {
        $parent = $source->getParent($name);
        $call = $parent?->kind === NodeKind::Expression ? $source->getParent($parent) : null;

        return (
            $parent !== null
            && !in_array($parent->kind, self::NOT_CLASSES, strict: true)
            && !in_array($call?->kind, [NodeKind::FunctionCall, NodeKind::FunctionPartialApplication], strict: true)
        );
    }
}
