<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\CommandHelper;
use Illuminate\Console\Command;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

/**
 * Types `$this->argument()` and `$this->option()` from the command's own signature.
 */
final class CommandInputProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly CommandHelper $commands,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::exact(Command::class, 'argument'), MethodTarget::exact(Command::class, 'option')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $command = $invocation->receiverType->atomicTypes[0] ?? null;
        $name = $invocation->getArgument(0, '$key', 'key')?->type?->getLiteralString();
        if (!$command instanceof NamedObjectType || $name === null) {
            return null;
        }

        return $invocation->name === 'argument'
            ? $this->commands->getArgumentType($command->name, $name)
            : $this->commands->getOptionType($command->name, $name);
    }
}
