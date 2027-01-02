<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\PlainRelationHelper;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\InvocationKind;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function count;

/**
 * Types calls to relations that do not say what they are to, so that
 * `public function author(): BelongsTo` gives a `BelongsTo<User, Post>`.
 */
final class PlainRelationProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly PlainRelationHelper $relations,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::allMethods(Model::class)];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $models = $invocation->receiverType->atomicTypes ?? [];
        $model = $models[0] ?? null;
        if (
            count($models) !== 1
            || !$model instanceof NamedObjectType
            || $invocation->kind === InvocationKind::StaticMethod
            || $invocation->arguments !== []
        ) {
            return null;
        }

        $relation = $this->relations->find($model->name, $invocation->name, $context->codebase);

        return $relation === null ? null : Type::fromAtomic($relation);
    }
}
