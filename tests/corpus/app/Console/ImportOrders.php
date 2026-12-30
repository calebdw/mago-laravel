<?php

declare(strict_types=1);

namespace App\Console;

use App\Models\User;
use Illuminate\Console\Command;

class ImportOrders extends Command
{
    protected $signature = 'orders:import {user} {year?} {format=csv} {files?*} {--dry-run} {--limit=} {--chunk=100} {--only=*}';

    public function handle(): void
    {
        \Mago\confirm($this->argument('user'), 'string');
        \Mago\confirm($this->argument('year'), 'null|string');
        \Mago\confirm($this->argument('format'), 'string');
        \Mago\confirm($this->argument('files'), 'list<string>');
        \Mago\confirm($this->option('dry-run'), 'bool');
        \Mago\confirm($this->option('limit'), 'null|string');
        \Mago\confirm($this->option('chunk'), 'null|string');
        \Mago\confirm($this->option('only'), 'list<null|string>');
        \Mago\confirm(User::query()->findOrFail($this->argument('user')), 'App\Models\User');
    }
}
