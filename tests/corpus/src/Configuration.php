<?php

declare(strict_types=1);

namespace Corpus;

use Illuminate\Support\Facades\Config;

function configuration(): void
{
    \Mago\confirm(config('services.billing.key'), 'null|string');
    \Mago\confirm(config('services.billing.retries', 5), 'int');
    \Mago\confirm(config('services.billing')['sandbox'] ?? false, 'bool');
    \Mago\confirm(config('services.regions'), 'list<string>|null');
    \Mago\confirm(Config::get('services.billing.sandbox'), 'bool|null');
    \Mago\confirm(config()->get('services.billing.key'), 'null|string');
    \Mago\confirm(Config::array('services.regions'), 'list<string>');
    \Mago\confirm(Config::collection('services.regions'), 'Illuminate\Support\Collection<int, string>');

    // Neither says anything about the value the key has elsewhere.
    \Mago\confirm(config('services.billing.webhook'), 'mixed');
    \Mago\confirm(config('services.missing'), 'mixed');
}
