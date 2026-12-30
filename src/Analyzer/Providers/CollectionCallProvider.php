<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\DeclaredReturnType;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function count;

/**
 * Types the builder and relation methods that return a model's own collection.
 */
final class CollectionCallProvider implements MethodReturnTypeProvider
{
    private const BUILDER_METHODS = [
        'find',
        'findMany',
        'findOr',
        'findOrFail',
        'findOrNew',
        'fromQuery',
        'get',
        'hydrate',
    ];

    private const RELATION_METHODS = [
        ...self::BUILDER_METHODS,
        'createMany',
        'createManyQuietly',
        'forceCreateMany',
        'forceCreateManyQuietly',
        'getEager',
    ];

    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly ModelBuilderHelper $builderHelper,
        private readonly DeclaredReturnType $declaredReturnType,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([
            Builder::class => self::BUILDER_METHODS,
            Relation::class => self::RELATION_METHODS,
        ] as $class => $methods) {
            foreach ($methods as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $receivers = $context->invocation->receiverType->atomicTypes ?? [];
        $receiver = $receivers[0] ?? null;
        if (count($receivers) !== 1 || !$receiver instanceof NamedObjectType) {
            return null;
        }

        $model = $this->calls->getModel($receiver, $context->codebase);
        if ($model === null || $this->builderHelper->getCollectionClass($model->name) === Collection::class) {
            return null;
        }

        $name = $context->invocation->name;
        $class = $receiver->name;
        $method = $context->codebase->getDeclaringMethod($class, $name);
        $templates = ['TModel' => Type::fromAtomic($model)];
        if ($method === null) {
            $method = $context->codebase->getMethod(Builder::class, $name);
        }

        foreach ($context->codebase->getClass($class)->templates ?? [] as $index => $template) {
            $argument = $receiver->parameters[$index] ?? null;
            if ($argument !== null) {
                $templates[$template->name] = $argument;
            }
        }

        return $method === null ? null : $this->declaredReturnType->resolve($method, $templates, $context);
    }
}
