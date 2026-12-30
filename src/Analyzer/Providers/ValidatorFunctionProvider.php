<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ValidationHelper;
use Illuminate\Contracts\Validation\Validator;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * Types `validator($data, [...])` from the rules it gets.
 */
final class ValidatorFunctionProvider implements FunctionReturnTypeProvider
{
    public function __construct(
        private readonly ValidationHelper $validation,
    ) {}

    public function getTargets(): array
    {
        return [FunctionTarget::exact('validator')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $rules = $context->invocation->getArgument(1, '$rules', 'rules')?->type;
        $shape = $rules === null ? null : $this->validation->getShapeOfRules($rules);

        return $shape === null ? null : Type::namedObject(Validator::class, $shape);
    }
}
