<?php

declare(strict_types=1);

use CalebDW\MagoLaravel\LaravelExtension;
use Mago\Sdk\Worker;

require getcwd() . '/vendor/autoload.php';

(new Worker(LaravelExtension::create()))->run();
