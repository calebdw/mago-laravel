<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Tests;

use CalebDW\MagoLaravel\LaravelExtension;
use PHPUnit\Framework\TestCase;

final class LaravelExtensionTest extends TestCase
{
    public function testItRegistersTheLaravelAnalyzerPlugin(): void
    {
        $extension = LaravelExtension::create();

        self::assertSame('calebdw/mago-laravel', $extension->identifier);
        self::assertSame('Mago Laravel', $extension->name);
        self::assertSame('0.1.2', $extension->version);
        self::assertCount(0, $extension->linterRules);
        self::assertCount(1, $extension->analyzerPlugins);
        self::assertNull($extension->workerReducer);
    }
}
