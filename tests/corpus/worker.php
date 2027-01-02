<?php

declare(strict_types=1);

use CalebDW\MagoLaravel\LaravelExtension;
use CalebDW\MagoLaravel\Rule;
use Mago\Sdk\Worker;

$loader = require dirname(__DIR__, 2) . '/vendor/autoload.php';
$loader->addPsr4('App\\', __DIR__ . '/app');
$loader->addPsr4('Corpus\\', __DIR__ . '/src');
$loader->addPsr4('Corpus\\Fixes\\', __DIR__ . '/fixes');
$loader->addPsr4('Corpus\\Rules\\', __DIR__ . '/rules');
$loader->addPsr4('Database\\Factories\\', __DIR__ . '/database/factories');

(new Worker(LaravelExtension::create(
    basePath: __DIR__,
    forwardModelCalls: getenv('CORPUS') !== 'queries',
    rules: getenv('CORPUS') === 'rules' ? Rule::cases() : [],
)))->run();
