<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\PathHelper;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * Types `data_get($user, 'address.city')` and `data_get($users, '*.name')`.
 */
final class DataGetProvider implements FunctionReturnTypeProvider
{
    public function __construct(
        private readonly PathHelper $paths,
    ) {}

    public function getTargets(): array
    {
        return [FunctionTarget::exact('data_get')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $target = $invocation->getArgument(0, '$target', 'target')?->type;

        return $target === null
            ? null
            : $this->paths->read(
                $target,
                $invocation->getArgument(1, '$key', 'key'),
                $invocation->getArgument(2, '$default', 'default'),
                $context->codebase,
            );
    }
}
