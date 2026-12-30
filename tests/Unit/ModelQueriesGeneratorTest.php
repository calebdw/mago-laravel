<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Tests;

use CalebDW\MagoLaravel\Generator\ModelQueriesGenerator;
use CalebDW\MagoLaravel\Generator\PatchIndex;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\TestCase;

use function dirname;
use function explode;

final class ModelQueriesGeneratorTest extends TestCase
{
    public function testItSpellsOutTheBuilderAMethodReturns(): void
    {
        $major = explode('.', Application::VERSION)[0];
        $patches = new PatchIndex(dirname(__DIR__, levels: 2) . '/patches/laravel-' . $major);
        $code = (new ModelQueriesGenerator($patches))->generate();

        self::assertMatchesRegularExpression(
            '/@return \\\\Illuminate\\\\Database\\\\Eloquent\\\\Builder<TModel>\n \*\/\npublic function where\(/',
            $code,
        );
        self::assertMatchesRegularExpression(
            '/@return \\\\Illuminate\\\\Database\\\\Eloquent\\\\Builder<TModel>\n \*\/\npublic function orderBy\(/',
            $code,
        );
        self::assertStringNotContainsString('@return $this', $code);
        self::assertStringNotContainsString('function save(', $code);
    }
}
