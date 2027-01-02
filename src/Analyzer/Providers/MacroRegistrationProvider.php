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
use Mago\Sdk\Analyzer\InvocationKind;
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

        $isBuilder = is_a($class, Builder::class, allow_string: true);
        // Laravel binds a macro that all builders have, and passes the builder to one that a single builder has.
        $bound = match (true) {
            $isBuilder && $context->invocation->kind === InvocationKind::InstanceMethod => null,
            $isBuilder => Type::namedObject($class, Type::namedObject(Model::class)),
            default => Type::namedObject($class),
        };

        return new EffectiveCallableSignature([
            new CallableParameter('$name', Type::string()),
            new CallableParameter(
                '$macro',
                Type::union(Type::object(), Type::string(), Type::array(Type::int(), Type::mixed())),
                closureThisType: $bound,
            ),
        ], displayName: $class . '::macro');
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return null;
    }
}
