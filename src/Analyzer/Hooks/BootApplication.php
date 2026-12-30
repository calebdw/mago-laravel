<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Support\Application;
use Mago\Sdk\Analyzer\InitializationContext;
use Mago\Sdk\Analyzer\InitializationHook;

/**
 * Boots the application up front, as Mago only logs a provider that throws and
 * the analysis would otherwise carry on without any of the types it needs.
 */
final class BootApplication implements InitializationHook
{
    public function __construct(
        private readonly Application $application,
    ) {}

    public function initialize(InitializationContext $context): void
    {
        $this->application->boot();
    }
}
