<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\AuthHelper;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

final class AuthMethodProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly AuthHelper $auth,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([Auth::class, AuthManager::class, Factory::class] as $class) {
            $targets[] = MethodTarget::exact($class, 'guard');
            $targets[] = MethodTarget::exact($class, 'user');
            $targets[] = MethodTarget::exact($class, 'authenticate');
        }

        return [...$targets, MethodTarget::exact(Guard::class, 'user'), MethodTarget::exact(Request::class, 'user')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): Type
    {
        return match ($context->invocation->name) {
            'guard' => $this->auth->getGuardType(
                $context->invocation->getArgument(0, '$name', 'name')?->type?->getLiteralString(),
            ),
            'authenticate' => $this->auth->getUserType(),
            // Only `$request->user()` takes the name of a guard.
            default => TypeParser::nullable(
                $this->auth->getUserTypeOf(
                    $context->invocation->getArgument(0, '$guard', 'guard')?->type?->getLiteralString(),
                ),
            ),
        };
    }
}
