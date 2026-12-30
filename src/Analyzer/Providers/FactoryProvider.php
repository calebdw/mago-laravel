<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\FactoryCount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use ReflectionMethod;
use Throwable;

use function array_key_exists;
use function count;
use function is_a;
use function method_exists;

/**
 * Finds the factory of a model, however it is configured.
 */
final class FactoryProvider implements MethodReturnTypeProvider
{
    /** @var array<string, string|null> */
    private array $factories = [];

    public function getTargets(): array
    {
        return [MethodTarget::exact(Model::class, 'factory'), MethodTarget::exact(HasFactory::class, 'factory')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $receivers = $context->invocation->receiverType->atomicTypes ?? [];
        $model = $receivers[0] ?? null;
        if (count($receivers) !== 1 || !$model instanceof NamedObjectType) {
            return null;
        }

        $factory = $this->getFactory($model->name);
        if ($factory === null) {
            return null;
        }

        $type = ($context->codebase->getClass($factory)->templates ?? []) === []
            ? TypeParser::plainObject($factory)
            : Type::namedObject($factory, Type::fromAtomic($model));
        $count = $context->invocation->getArgument(0, '$count', 'count')?->type;

        return $count === null ? $type : FactoryCount::apply($type, $count);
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
