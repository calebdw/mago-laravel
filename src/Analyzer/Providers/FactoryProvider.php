<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\FactoryCount;
use CalebDW\MagoLaravel\Support\FactoryHelper;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function count;

/**
 * Finds the factory of a model, however it is configured.
 */
final class FactoryProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly FactoryHelper $factories,
    ) {}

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

        $type = $this->factories->getFactoryType($model, $context->codebase);
        if ($type === null) {
            return null;
        }

        $count = $context->invocation->getArgument(0, '$count', 'count')?->type;

        return $count === null ? $type : FactoryCount::apply($type, $count);
    }
}
