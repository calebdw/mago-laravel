<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use ReflectionMethod;
use Throwable;

use function array_key_exists;
use function is_a;
use function method_exists;

/**
 * Knows which factory a model has.
 */
final class FactoryHelper
{
    /** @var array<string, string|null> */
    private array $factories = [];

    public function getFactoryType(NamedObjectType $model, Codebase $codebase): ?Type
    {
        $factory = $this->getFactory($model->name);
        if ($factory === null) {
            return null;
        }

        return ($codebase->getClass($factory)->templates ?? []) === []
            ? TypeParser::plainObject($factory)
            : Type::namedObject($factory, Type::fromAtomic($model));
    }

    private function getFactory(string $model): ?string
    {
        return array_key_exists($model, $this->factories)
            ? $this->factories[$model]
            : ($this->factories[$model] = $this->findFactory($model));
    }

    private function findFactory(string $model): ?string
    {
        if (!is_a($model, Model::class, allow_string: true) || !method_exists($model, 'factory')) {
            return null;
        }

        try {
            /** @var mixed $factory */
            $factory = (new ReflectionMethod($model, 'factory'))->invoke(null);
        } catch (Throwable) {
            return null;
        }

        return $factory instanceof Factory ? $factory::class : null;
    }
}
