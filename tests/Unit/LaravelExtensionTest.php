<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Tests;

use CalebDW\MagoLaravel\LaravelExtension;
use CalebDW\MagoLaravel\Linter\LinterRules;
use PHPUnit\Framework\TestCase;

use function count;

final class LaravelExtensionTest extends TestCase
{
    public function testItRegistersTheLaravelAnalyzerPlugin(): void
    {
        $extension = LaravelExtension::create();

        self::assertSame('calebdw/mago-laravel', $extension->identifier);
        self::assertSame('Mago Laravel', $extension->name);
        self::assertCount(count(LinterRules::all()), $extension->linterRules);
        self::assertCount(1, $extension->analyzerPlugins);
        self::assertNull($extension->workerReducer);
    }
}
