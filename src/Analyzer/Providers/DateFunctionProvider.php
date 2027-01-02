<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\DateHelper;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * Types `now()` and `today()` with the class given to `Date::use()`.
 */
final class DateFunctionProvider implements FunctionReturnTypeProvider
{
    public function getTargets(): array
    {
        return [
            FunctionTarget::exact('now'),
            FunctionTarget::exact('today'),
            FunctionTarget::exact('Illuminate\\Support\\now'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return DateHelper::getType();
    }
}
