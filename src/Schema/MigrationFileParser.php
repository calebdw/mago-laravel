<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Schema;

use CalebDW\MagoLaravel\Support\FileHelper;
use CalebDW\MagoLaravel\Support\ModelHelper;
use CalebDW\MagoLaravel\Support\SqlSchemaHelper;
use PhpParser\Error;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use SplFileInfo;

use function file_get_contents;
use function uasort;

final class MigrationFileParser
{
    /** @var array<string, SplFileInfo>|null */
    private ?array $files = null;

    /** @var list<string>|null */
    private ?array $directories = null;

    public function __construct(
        private Parser $parser,
        /** @var string[] */
        private array $databaseMigrationPath,
        private FileHelper $fileHelper,
        private bool $scanMigrations,
        private ModelHelper $modelHelper,
        private SqlSchemaHelper $sqlSchemaHelper,
        string $currentWorkingDirectory = '',
    ) {
        if ($this->databaseMigrationPath !== []) {
            return;
        }

        $this->databaseMigrationPath = [$currentWorkingDirectory . '/database/migrations'];
    }

    public function parseMigrations(ModelSchema &$modelSchema): void
    {
        $schemaParser = new MigrationSchemaParser($modelSchema, $this->modelHelper, $this->sqlSchemaHelper);

        foreach ($this->files() as $file) {
            try {
                $schemaParser->addStatements($this->parse($file));
            } catch (Error) {
                continue;
            }
        }
    }

    /** @return array<int, Stmt> */
    private function parse(SplFileInfo $file): array
    {
        $statements = $this->parser->parse((string) file_get_contents($file->getPathname())) ?? [];

        /** @var array<int, Stmt> */
        return (new NodeTraverser(new NameResolver()))->traverse($statements);
    }

    /** @return list<string> */
    public function directories(): array
    {
        if ($this->directories !== null) {
            return $this->directories;
        }

        return $this->directories = $this->scanMigrations
            ? $this->fileHelper->getDirectories($this->databaseMigrationPath)
            : [];
    }

    /** @return array<string, SplFileInfo> */
    public function files(): array
    {
        if ($this->files !== null) {
            return $this->files;
        }

        if (!$this->scanMigrations) {
            return $this->files = [];
        }

        $this->files = $this->fileHelper->getFiles($this->databaseMigrationPath, '/\.php$/i', recursive: false);

        uasort($this->files, static fn($a, $b) => $a->getFilename() <=> $b->getFilename());

        return $this->files;
    }
}
