<?php

declare(strict_types=1);

use CalebDW\MagoLaravel\LaravelExtension;
use Mago\Sdk\Worker;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    foreach (['App\\' => '/app/', 'Database\\Factories\\' => '/database/factories/'] as $prefix => $directory) {
        $file = __DIR__ . $directory . strtr(substr($class, strlen($prefix)), '\\', '/') . '.php';
        if (str_starts_with($class, $prefix) && is_file($file)) {
            require $file;
        }
    }
});

(new Worker(LaravelExtension::create(basePath: __DIR__)))->run();
