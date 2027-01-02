<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ValidationHelper;
use Illuminate\Contracts\Validation\Factory as FactoryContract;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Factory;
use Illuminate\Validation\Validator;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

use function is_a;

/**
 * Types `$request->validate([...])` and `Validator::make($data, [...])` from the rules they get.
 */
final class ValidateCallProvider implements MethodReturnTypeProvider
{
    private const string MCP_REQUEST = 'Laravel\\Mcp\\Request';

    public function __construct(
        private readonly ValidationHelper $validation,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(self::MCP_REQUEST, 'validate'),
            MethodTarget::exact(Request::class, 'validate'),
            MethodTarget::exact(Request::class, 'validateWithBag'),
            MethodTarget::exact(ValidatesRequests::class, 'validate'),
            MethodTarget::exact(ValidatesRequests::class, 'validateWithBag'),
            MethodTarget::exact(ValidatorFacade::class, 'make'),
            MethodTarget::exact(ValidatorFacade::class, 'validate'),
            MethodTarget::exact(FactoryContract::class, 'make'),
            MethodTarget::exact(Factory::class, 'make'),
            MethodTarget::exact(Factory::class, 'validate'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $class = $invocation->declaringClass ?? '';
        $position = match (true) {
            $class === self::MCP_REQUEST => 0,
            is_a($class, Request::class, allow_string: true) => $invocation->name === 'validate' ? 0 : 1,
            $class === ValidatesRequests::class && $invocation->name !== 'validate' => 2,
            default => 1,
        };
        $rules = $invocation->getArgument($position, '$rules', 'rules')?->type;
        $shape = $rules === null ? null : $this->validation->getShapeOfRules($rules);

        return match (true) {
            $shape === null || $invocation->name !== 'make' => $shape,
            $class === FactoryContract::class => Type::namedObject(ValidatorContract::class, $shape),
            default => Type::namedObject(Validator::class, $shape),
        };
    }
}
