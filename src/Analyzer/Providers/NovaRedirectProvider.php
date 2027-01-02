<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function count;

/**
 * Nova's `Action::redirect()` is an action when it is given a name and a URL, and a response with only a URL.
 */
final class NovaRedirectProvider implements MethodReturnTypeProvider
{
    private const string ACTION = 'Laravel\\Nova\\Actions\\Action';

    private const string RESPONSE = 'Laravel\\Nova\\Actions\\ActionResponse';

    public function getTargets(): array
    {
        return [MethodTarget::exact(self::ACTION, 'redirect')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $receiver = $context->invocation->receiverType->atomicTypes[0] ?? null;
        $name = $receiver instanceof NamedObjectType ? $receiver->name : self::ACTION;

        return match (count($context->invocation->arguments)) {
            1 => TypeParser::plainObject(self::RESPONSE),
            2 => TypeParser::plainObject($name),
            default => null,
        };
    }
}
