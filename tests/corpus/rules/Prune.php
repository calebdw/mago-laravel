<?php

declare(strict_types=1);

namespace Corpus\Rules;

use Illuminate\Console\Command;

final class Prune extends Command
{
    protected $signature = 'prune {user} {--F|force}';

    public function handle(): void
    {
        $this->argument('user');
        $this->argument('command');
        $this->option('force');
        $this->option('verbose');
        $this->option('env');

        // @mago-expect analysis:laravel/eloquent/laravel-undefined-command-input
        $this->argument('usr');
        // @mago-expect analysis:laravel/eloquent/laravel-undefined-command-input
        $this->option('foce');
    }
}
