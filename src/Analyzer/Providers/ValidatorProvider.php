<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\LiteralHelper;
use CalebDW\MagoLaravel\Support\ValidationHelper;
use Illuminate\Validation\Validator;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

/**
 * Reads the data off a validator. Its contract knows the type, but Laravel's
 * own class says `array` again.
 */
final class ValidatorProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ValidationHelper $validation,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(Validator::class, 'validate'),
            MethodTarget::exact(Validator::class, 'validated'),
            MethodTarget::exact(Validator::class, 'safe'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $validator = $invocation->receiverType->atomicTypes[0] ?? null;
        $data = $validator instanceof NamedObjectType ? $validator->parameters[0] ?? null : null;
        if ($data === null || $invocation->name !== 'safe') {
            return $data;
        }

        $keys = LiteralHelper::getList($invocation->getArgument(0, '$keys', 'keys')?->type);

        return $keys === null ? null : $this->validation->pick($data, $keys);
    }
}
