<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application as ApplicationContract;
use Orchestra\Testbench\Concerns\CreatesApplication;
use RuntimeException;
use Throwable;

use function define;
use function defined;
use function is_file;
use function microtime;
use function restore_error_handler;
use function restore_exception_handler;
use function sprintf;
use function trait_exists;

/**
 * The analyzed application, booted once per worker.
 */
final class Application
{
    private ?ApplicationContract $application = null;

    public function __construct(
        public readonly string $basePath,
        private readonly ?string $bootstrapFile = null,
    ) {}

    public function boot(): ApplicationContract
    {
        if ($this->application !== null) {
            return $this->application;
        }

        // Lets the application skip work that makes no sense during an analysis.
        if (!defined('__MAGO_RUNNING__')) {
            define('__MAGO_RUNNING__', value: true);
        }

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        try {
            $application = $this->create();
            $application->make(Kernel::class)->bootstrap();
        } catch (Throwable $throwable) {
            throw new RuntimeException(
                sprintf(
                    'Could not boot your Laravel application in `%s`: %s in %s:%d',
                    $this->basePath,
                    $throwable->getMessage(),
                    $throwable->getFile(),
                    $throwable->getLine(),
                ),
                previous: $throwable,
            );
        }

        // Laravel turns every warning into an exception, which the worker's own
        // stream handling does not expect.
        restore_error_handler();
        restore_exception_handler();

        return $this->application = $application;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return $this->boot()->make('config')->get($key, $default);
    }

    private function create(): ApplicationContract
    {
        $file = $this->bootstrapFile ?? $this->basePath . '/bootstrap/app.php';
        if (is_file($file)) {
            $application = require $file;

            return $application instanceof ApplicationContract
                ? $application
                : throw new RuntimeException(sprintf('`%s` should return your Laravel application.', $file));
        }

        if (trait_exists(CreatesApplication::class)) {
            return ApplicationResolver::resolve($this->basePath);
        }

        throw new RuntimeException(
            'There is no `bootstrap/app.php` here. Working on a package? Install orchestra/testbench.',
        );
    }
}
