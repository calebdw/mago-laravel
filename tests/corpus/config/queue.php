<?php

declare(strict_types=1);

return [
    'default' => 'redis',
    'connections' => [
        'patient' => ['driver' => 'redis', 'queue' => 'default', 'after_commit' => true],
    ],
];
