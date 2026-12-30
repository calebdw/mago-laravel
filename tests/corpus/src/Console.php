<?php

declare(strict_types=1);

namespace Corpus;

use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function (): void {
    \Mago\confirm($this, '$this(Illuminate\Foundation\Console\ClosureCommand)');

    $this->comment('Stay hungry.');
})->purpose('Display an inspiring quote');
