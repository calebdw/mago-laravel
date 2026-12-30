<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Support\Facades\Artisan;
use Mago\Sdk\Analyzer\CallableSignatureOverride;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;

/**
 * Binds the closure of `Artisan::command()` to its command, which the `@method`
 * tag of the facade cannot express.
 */
final class ArtisanCommandProvider implements
    CallableSignatureOverride,
    CallableSignatureProvider,
    MethodReturnTypeProvider
{
    public function getTargets(): array
    {
        return [MethodTarget::exact(Artisan::class, 'command')];
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): EffectiveCallableSignature
    {
        return new EffectiveCallableSignature([
            new CallableParameter(name: '$signature', type: Type::string()),
            new CallableParameter(
                name: '$callback',
                type: Type::namedObject(\Closure::class),
                closureThisType: Type::namedObject(ClosureCommand::class),
            ),
        ], displayName: 'Artisan::command');
    }

    public function getReturnType(ReturnTypeProviderContext $context): Type
    {
        return Type::namedObject(ClosureCommand::class);
    }
}
