<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use Mago\Sdk\Analyzer\InitializationContext;
use Mago\Sdk\Analyzer\InitializationHook;
use RuntimeException;

use function file_get_contents;

final class LaravelStubs implements InitializationHook
{
    public function initialize(InitializationContext $context): void
    {
        $stub = file_get_contents(__DIR__ . '/../../../stubs/Attribute.php');

        if ($stub === false) {
            throw new RuntimeException('Unable to load the Laravel Attribute stub.');
        }

        $context->addStub('laravel/Attribute.php', $stub);
    }
}
