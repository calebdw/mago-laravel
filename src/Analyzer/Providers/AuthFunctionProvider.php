<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\AuthHelper;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

final class AuthFunctionProvider implements FunctionReturnTypeProvider
{
    public function __construct(
        private readonly AuthHelper $auth,
    ) {}

    public function getTargets(): array
    {
        return [FunctionTarget::exact('auth')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): Type
    {
        $guard = $context->invocation->getArgument(0, '$guard', 'guard');

        return $guard === null
            ? $this->auth->getManagerType()
            : $this->auth->getGuardType($guard->type?->getLiteralString());
    }
}
