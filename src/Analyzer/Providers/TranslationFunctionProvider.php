<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\TranslationHelper;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * Types `__('auth.failed')` and `trans('auth.failed')`.
 */
final class TranslationFunctionProvider implements FunctionReturnTypeProvider
{
    public function __construct(
        private readonly TranslationHelper $translations,
    ) {}

    public function getTargets(): array
    {
        return [FunctionTarget::exact('__'), FunctionTarget::exact('trans')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return $this->translations->getType($context->invocation);
    }
}
