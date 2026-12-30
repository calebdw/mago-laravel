<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\MacroHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\CallableSignatureOverride;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function is_a;

/**
 * Binds the closure of a macro to the class it is registered on.
 */
final class MacroRegistrationProvider implements
    CallableSignatureOverride,
    CallableSignatureProvider,
    MethodReturnTypeProvider
{
    public function __construct(
        private readonly MacroHelper $macros,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::anyClass('macro')];
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $receiver = $context->invocation->receiverType->atomicTypes[0] ?? null;
        $class = $receiver instanceof NamedObjectType ? $this->macros->getSources($receiver->name)[0] ?? null : null;
        if ($class === null || !$this->macros->isMacroable($class)) {
            return null;
        }

        return new EffectiveCallableSignature([
            new CallableParameter('$name', Type::string()),
            new CallableParameter(
                '$macro',
                Type::union(Type::object(), Type::string(), Type::array(Type::int(), Type::mixed())),
                closureThisType: is_a($class, Builder::class, allow_string: true)
                    ? Type::namedObject($class, Type::namedObject(Model::class))
                    : Type::namedObject($class),
            ),
        ], displayName: $class . '::macro');
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return null;
    }
}
