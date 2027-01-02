<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\TranslationHelper;
use Illuminate\Contracts\Translation\Translator as TranslatorContract;
use Illuminate\Support\Facades\Lang;
use Illuminate\Translation\Translator;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * Types `Lang::get('auth.failed')`.
 */
final class TranslationMethodProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly TranslationHelper $translations,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(Lang::class, 'get'),
            MethodTarget::exact(Translator::class, 'get'),
            MethodTarget::exact(TranslatorContract::class, 'get'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return $this->translations->getType($context->invocation);
    }
}
