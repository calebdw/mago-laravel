<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Generator;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function file_get_contents;
use function preg_match_all;

use const PREG_SET_ORDER;

/**
 * Finds the patch of a class.
 */
final class PatchIndex
{
    /** @var array<string, string>|null */
    private ?array $files = null;

    public function __construct(
        private readonly string $directory,
    ) {}

    public function getFile(string $class): ?string
    {
        $this->files ??= $this->index();

        return $this->files[$class] ?? null;
    }

    /** @return array<string, string> */
    private function index(): array
    {
        $files = [];
        $directory = new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS);

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator($directory) as $file) {
            $matches = [];
            preg_match_all(
                '/^\s*(?:namespace\s+(?<namespace>[\w\\\\]+)|(?:abstract\s+|final\s+)?(?:class|trait|interface)\s+(?<class>\w+))/m',
                (string) file_get_contents($file->getPathname()),
                $matches,
                PREG_SET_ORDER,
            );

            $namespace = '';
            foreach ($matches as $match) {
                if (($match['class'] ?? '') === '') {
                    $namespace = $match['namespace'] . '\\';

                    continue;
                }

                $files[$namespace . $match['class']] = $file->getPathname();
            }
        }

        return $files;
    }
}
