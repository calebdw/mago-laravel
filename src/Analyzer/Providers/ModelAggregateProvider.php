<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ArrayHelper;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\LiteralHelper;
use CalebDW\MagoLaravel\Support\StoredTypeHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function count;
use function end;
use function explode;
use function str_starts_with;
use function strtolower;

/**
 * Types `Post::query()->max('id')`, which gives what the database holds, without any cast.
 */
final class ModelAggregateProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly StoredTypeHelper $stored,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([ModelCallProvider::QUERIES, Builder::class, QueryBuilder::class, Relation::class] as $class) {
            $targets[] = MethodTarget::exact($class, 'aggregate');
            $targets[] = MethodTarget::exact($class, 'max');
            $targets[] = MethodTarget::exact($class, 'min');
        }

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        if (!str_starts_with($invocation->declaringClass ?? 'Illuminate\\', 'Illuminate\\')) {
            return null;
        }

        if ($invocation->name !== 'aggregate') {
            return $this->getLimit(
                $invocation,
                $invocation->getArgument(0, '$column', 'column')?->type,
                $context->codebase,
            );
        }

        $columns = $invocation->getArgument(1, '$columns', 'columns')?->type;

        return match (strtolower(
            $invocation->getArgument(0, '$function', 'function')?->type?->getLiteralString() ?? '',
        )) {
            'max', 'min' => $this->getLimit($invocation, self::getOnly($columns), $context->codebase),
            'count' => Type::union(Type::int(), Type::null()),
            'avg', 'sum' => Type::union(Type::int(), Type::float(), TypeParser::numericString(), Type::null()),
            default => null,
        };
    }

    /** The lowest or highest value of a column, or null when there are no rows. */
    private function getLimit(Invocation $invocation, ?Type $name, Codebase $codebase): ?Type
    {
        $column = $name?->getLiteralString();
        if ($column === null) {
            return null;
        }

        $segments = explode('.', $column);
        $types = [Type::null()];
        foreach ($invocation->receiverType->atomicTypes ?? [] as $receiver) {
            $model = $receiver instanceof NamedObjectType ? $this->calls->getModel($receiver, $codebase) : null;
            $type = $model === null ? null : $this->stored->getType($model->name, end($segments));
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return ArrayHelper::unique($types);
    }

    /** The one column in a list like `['id']`. */
    private static function getOnly(?Type $columns): ?Type
    {
        $keys = LiteralHelper::getList($columns);

        return $keys === null || count($keys) !== 1 ? null : Type::literalString($keys[0]);
    }
}
