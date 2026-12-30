<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Tests;

use PHPUnit\Framework\TestCase;

use function array_map;
use function basename;
use function dirname;
use function file_get_contents;
use function glob;

use const GLOB_ONLYDIR;

final class PresetTest extends TestCase
{
    public function testEachPresetUsesItsOwnPatchesAndExcludesTheOthers(): void
    {
        $root = dirname(__DIR__, levels: 2);
        $directories = glob($root . '/patches/*', GLOB_ONLYDIR);
        $versions = $directories === false ? [] : array_map(basename(...), $directories);

        self::assertNotSame([], $versions);

        foreach ($versions as $version) {
            $preset = (string) file_get_contents($root . '/presets/' . $version . '.toml');

            self::assertFileExists($root . '/patches/' . $version . '/EloquentBuilder.php');

            foreach ($versions as $other) {
                $setting = $other === $version ? 'patches' : 'excludes';

                self::assertStringContainsString(
                    $setting . ' = ["vendor/calebdw/mago-laravel/patches/' . $other . '"',
                    $preset,
                );
            }
        }
    }
}
