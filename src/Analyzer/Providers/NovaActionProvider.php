<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_change_key_case;
use function array_keys;
use function array_map;
use function count;
use function strtolower;

/**
 * Nova's `Action::redirect()` and the like are an action when they are given a name as well, and a response otherwise.
 */
final class NovaActionProvider implements MethodReturnTypeProvider
{
    private const string ACTION = 'Laravel\\Nova\\Actions\\Action';

    private const string RESPONSE = 'Laravel\\Nova\\Actions\\ActionResponse';

    /** How many arguments make it an action. */
    private const array ARGUMENTS = ['danger' => 2, 'modal' => 3, 'openInNewTab' => 2, 'redirect' => 2];

    public function getTargets(): array
    {
        return array_map(static fn(string $method): MethodTarget => MethodTarget::exact(
            self::ACTION,
            $method,
        ), array_keys(self::ARGUMENTS));
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $receiver = $context->invocation->receiverType->atomicTypes[0] ?? null;
        $wanted = array_change_key_case(self::ARGUMENTS)[strtolower($context->invocation->name)] ?? null;
        foreach ($context->invocation->arguments as $argument) {
            if ($argument->unpacked) {
                return null;
            }
        }

        return count($context->invocation->arguments) === $wanted
            ? TypeParser::plainObject($receiver instanceof NamedObjectType ? $receiver->name : self::ACTION)
            : TypeParser::plainObject(self::RESPONSE);
    }
}
