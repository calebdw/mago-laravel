<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * `response($content)` and `view($name)` only give their factory without any argument, not when it is null.
 */
final class ResponseFunctionProvider implements FunctionReturnTypeProvider
{
    public function getTargets(): array
    {
        return [FunctionTarget::exact('response'), FunctionTarget::exact('view')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $arguments = $context->invocation->arguments;
        if (($arguments[0] ?? null)?->unpacked) {
            return null;
        }

        return TypeParser::plainObject(match ([$context->invocation->name, $arguments === []]) {
            ['response', true] => ResponseFactory::class,
            ['response', false] => Response::class,
            ['view', true] => Factory::class,
            default => View::class,
        });
    }
}
