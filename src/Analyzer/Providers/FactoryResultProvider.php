<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ExtendsHelper;
use CalebDW\MagoLaravel\Support\FactoryCount;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function count;
use function is_a;

/**
 * Tells whether `create()` returns a model or a collection of them.
 */
final class FactoryResultProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ModelBuilderHelper $builderHelper,
        private readonly ExtendsHelper $extends,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(Factory::class, 'count'),
            MethodTarget::exact(Factory::class, 'times'),
            MethodTarget::exact(Factory::class, 'create'),
            MethodTarget::exact(Factory::class, 'make'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $receivers = $context->invocation->receiverType->atomicTypes ?? [];
        $factory = $receivers[0] ?? null;
        if (count($receivers) !== 1 || !$factory instanceof NamedObjectType || $factory->name === Factory::class) {
            return null;
        }

        if ($context->invocation->name === 'count' || $context->invocation->name === 'times') {
            $count = $context->invocation->getArgument(0, '$count', 'count')?->type;

            return $count === null ? null : FactoryCount::apply(Type::fromAtomic($factory), $count);
        }

        $model = $this->getModel($factory);
        if ($model === null) {
            return null;
        }

        return FactoryCount::isCounted($factory)
            ? $this->builderHelper->getCollectionType($model, $context->codebase)
            : Type::fromAtomic($model);
    }

    private function getModel(NamedObjectType $factory): ?NamedObjectType
    {
        $model = $factory->parameters[0]->atomicTypes[0] ?? null;
        if ($model instanceof NamedObjectType) {
            return $model;
        }

        $class = $this->extends->getArgument($factory->name, Factory::class);

        return $class !== null && is_a($class, Model::class, allow_string: true)
            ? new NamedObjectType($class, null, null, false, false, null, false)
            : null;
    }
}
