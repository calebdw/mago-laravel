<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function chdir;
use function copy;
use function dirname;
use function exec;
use function file_get_contents;
use function getcwd;
use function implode;
use function is_file;
use function unlink;

final class FixTest extends TestCase
{
    private const CORPUS = __DIR__ . '/../corpus';

    private const FILE = self::CORPUS . '/fixes/Fixes.php';

    protected function tearDown(): void
    {
        if (is_file(self::FILE)) {
            unlink(self::FILE);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function fixes(): iterable
    {
        yield 'safe' => ['', 'safe.stub'];
        yield 'potentially unsafe' => ['--potentially-unsafe', 'potentially-unsafe.stub'];
    }

    #[DataProvider('fixes')]
    public function testItFixesWhatTheRulesReport(string $option, string $expected): void
    {
        copy(self::CORPUS . '/fixes/before.stub', self::FILE);

        $output = [];
        $directory = (string) getcwd();
        chdir(self::CORPUS);
        exec(
            dirname(__DIR__, levels: 2) . "/vendor/bin/mago --config fixes.toml analyze --fix {$option} 2>&1",
            $output,
        );
        chdir($directory);

        self::assertSame(
            file_get_contents(self::CORPUS . '/fixes/' . $expected),
            file_get_contents(self::FILE),
            implode("\n", $output),
        );
    }
}
