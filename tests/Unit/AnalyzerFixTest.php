<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function chdir;
use function copy;
use function dirname;
use function exec;
use function getcwd;
use function implode;
use function is_file;
use function unlink;

final class AnalyzerFixTest extends TestCase
{
    private const CORPUS = __DIR__ . '/../corpus';

    private const FILE = self::CORPUS . '/fixes/AnalyzerFixes.php';

    protected function tearDown(): void
    {
        if (is_file(self::FILE)) {
            unlink(self::FILE);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function stubs(): iterable
    {
        yield 'conditions' => ['conditions'];
        yield 'factories' => ['factories'];
        yield 'shorthands' => ['shorthands'];
    }

    #[DataProvider('stubs')]
    public function testItFixesWhatTheRulesReport(string $stub): void
    {
        $directory = self::CORPUS . '/fixes/' . $stub;
        copy($directory . '.before.stub', self::FILE);

        $output = $this->fix('');
        self::assertFileEquals($directory . '.safe.stub', self::FILE, $output);

        $output = $this->fix('--potentially-unsafe');
        self::assertFileEquals($directory . '.potentially-unsafe.stub', self::FILE, $output);

        $output = $this->fix('--potentially-unsafe');
        self::assertFileEquals($directory . '.potentially-unsafe.stub', self::FILE, 'Nothing is left. ' . $output);
    }

    private function fix(string $option): string
    {
        $output = [];
        $directory = (string) getcwd();
        chdir(self::CORPUS);
        exec(
            dirname(__DIR__, levels: 2) . "/vendor/bin/mago --config fixes.toml analyze --fix {$option} 2>&1",
            $output,
        );
        chdir($directory);

        return implode("\n", $output);
    }
}
