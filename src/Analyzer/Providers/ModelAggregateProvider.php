<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ArrayHelper;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\ModelPropertyHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;

use function end;
use function explode;

/**
 * Types `Post::query()->max('id')`, which gives what the database holds, without any cast.
 */
final class ModelAggregateProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly ModelPropertyHelper $properties,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([ModelCallProvider::QUERIES, Builder::class, QueryBuilder::class, Relation::class] as $class) {
            $targets[] = MethodTarget::exact($class, 'max');
            $targets[] = MethodTarget::exact($class, 'min');
        }

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $column = $context->invocation->getArgument(0, '$column', 'column')?->type?->getLiteralString();
        if ($column === null) {
            return null;
        }

        $segments = explode('.', $column);
        $types = [Type::null()];
        foreach ($context->invocation->receiverType->atomicTypes ?? [] as $receiver) {
            $model = $receiver instanceof NamedObjectType
                ? $this->calls->getModel($receiver, $context->codebase)
                : null;
            $type = $model === null ? null : $this->properties->getStored($model->name, end($segments));
            if ($type === null || ArrayHelper::isMixed($type)) {
                return null;
            }

            $types[] = self::withDatabaseTypes($type);
        }

        return ArrayHelper::unique($types);
    }

    /** A database has no booleans, and some give a float as a string. */
    private static function withDatabaseTypes(Type $type): Type
    {
        $types = [];
        foreach ($type->atomicTypes as $atomicType) {
            $types[] = match ($atomicType instanceof ScalarType ? $atomicType->kind : null) {
                ScalarTypeKind::Boolean => Type::union(Type::bool(), Type::int()),
                ScalarTypeKind::Float => Type::union(Type::float(), Type::int(), TypeParser::numericString()),
                default => Type::fromAtomic($atomicType),
            };
        }

        return TypeParser::union(...$types);
    }
}
