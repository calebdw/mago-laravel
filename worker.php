<?php

declare(strict_types=1);

use CalebDW\MagoLaravel\LaravelExtension;
use Mago\Sdk\Worker;

// Booting a large application takes more than PHP's default limit.
ini_set('memory_limit', '-1');

require getcwd() . '/vendor/autoload.php';

(new Worker(LaravelExtension::create()))->run();
