<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\UndeclaredReturnTypeProvider;

use function array_keys;
use function array_map;
use function count;
use function is_a;
use function str_starts_with;
use function strlen;

/**
 * Types calls with a name of your own in them, such as `redirect('/')->withError('No')`
 * and `DB::table('users')->whereEmail('a@b.c')`.
 */
final class MagicCallProvider implements
    CallableSignatureProvider,
    MethodReturnTypeProvider,
    UndeclaredReturnTypeProvider
{
    private const array PREFIXES = [
        Builder::class => 'where',
        RedirectResponse::class => 'with',
        View::class => 'with',
    ];

    public function getTargets(): array
    {
        return array_map(MethodTarget::allMethods(...), array_keys(self::PREFIXES));
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $receiver = self::getReceiver($context->invocation);

        return (
            $receiver === null
                ? null
                : new EffectiveCallableSignature(
                    [
                        new CallableParameter('$value', Type::mixed()),
                        new CallableParameter('$values', Type::mixed(), variadic: true),
                    ],
                    displayName: $receiver->name . '::' . $context->invocation->name,
                )
        );
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $receiver = self::getReceiver($context->invocation);

        return $receiver === null ? null : Type::fromAtomic($receiver);
    }

    private static function getReceiver(Invocation $invocation): ?NamedObjectType
    {
        $receivers = $invocation->receiverType->atomicTypes ?? [];
        $receiver = $receivers[0] ?? null;
        if (count($receivers) !== 1 || !$receiver instanceof NamedObjectType) {
            return null;
        }

        foreach (self::PREFIXES as $class => $prefix) {
            if (
                is_a($receiver->name, $class, allow_string: true)
                && str_starts_with($invocation->name, $prefix)
                && strlen($invocation->name) > strlen($prefix)
            ) {
                return $receiver;
            }
        }

        return null;
    }
}
