<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Mago\Sdk\Analyzer\Type;
use Throwable;

use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function is_a;
use function is_array;
use function is_string;

/**
 * Describes the guards and users in the `auth` configuration.
 */
final class AuthHelper
{
    public function __construct(
        private readonly Application $application,
    ) {}

    public function getManagerType(): Type
    {
        try {
            return Type::namedObject($this->application->boot()->make(Factory::class)::class);
        } catch (Throwable) {
            return Type::namedObject(Factory::class);
        }
    }

    public function getGuardType(?string $guard): Type
    {
        if ($guard === null) {
            return Type::namedObject(StatefulGuard::class);
        }

        try {
            return Type::namedObject($this->application->boot()->make(Factory::class)->guard($guard)::class);
        } catch (Throwable) {
            return Type::namedObject(StatefulGuard::class);
        }
    }

    /** The guard is rarely known where its user is asked for, so any of the configured models will do. */
    public function getUserType(): Type
    {
        /** @var mixed $guards */
        $guards = $this->application->config('auth.guards');

        $models = [];
        foreach (is_array($guards) ? array_keys($guards) : [] as $guard) {
            $model = $this->getModel((string) $guard);
            if ($model !== null) {
                $models[] = $model;
            }
        }

        return (
            $models === []
                ? Type::namedObject(Authenticatable::class)
                : TypeParser::union(...array_map(Type::namedObject(...), array_values(array_unique($models))))
        );
    }

    /** The user of a guard that is named in the call. */
    public function getUserTypeOf(?string $guard): Type
    {
        $model = $guard === null ? null : $this->getModel($guard);

        return $model === null ? $this->getUserType() : Type::namedObject($model);
    }

    private function getModel(string $guard): ?string
    {
        /** @var mixed $provider */
        $provider = $this->application->config("auth.guards.{$guard}.provider");
        /** @var mixed $model */
        $model = is_string($provider) ? $this->application->config("auth.providers.{$provider}.model") : null;

        return is_string($model) && is_a($model, Authenticatable::class, allow_string: true) ? $model : null;
    }
}
