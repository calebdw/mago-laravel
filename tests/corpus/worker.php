<?php

declare(strict_types=1);

use CalebDW\MagoLaravel\LaravelExtension;
use CalebDW\MagoLaravel\Rule;
use Mago\Sdk\Worker;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    foreach (['App\\' => '/app/', 'Corpus\\Rules\\' => '/rules/', 'Database\\Factories\\' => '/database/factories/'] as $prefix => $directory) {
        $file = __DIR__ . $directory . strtr(substr($class, strlen($prefix)), '\\', '/') . '.php';
        if (str_starts_with($class, $prefix) && is_file($file)) {
            require $file;
        }
    }
});

(new Worker(LaravelExtension::create(
    basePath: __DIR__,
    forwardModelCalls: getenv('CORPUS') !== 'queries',
    rules: getenv('CORPUS') === 'rules' ? Rule::cases() : [],
)))->run();
