<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ArgumentHelper;
use CalebDW\MagoLaravel\Support\ArrayHelper;
use CalebDW\MagoLaravel\Support\ColumnHelper;
use CalebDW\MagoLaravel\Support\ShapeHelper;
use Illuminate\Support\Arr;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;

use function array_map;
use function implode;
use function str_contains;

use const INF;

/**
 * Types the `Arr` methods whose result depends on the keys they are given.
 */
final class ArrProvider implements MethodReturnTypeProvider
{
    private const array METHODS = [
        'collapse',
        'except',
        'flatten',
        'get',
        'keyBy',
        'only',
        'pluck',
        'pull',
        'select',
    ];

    public function __construct(
        private readonly ColumnHelper $columns,
        private readonly ShapeHelper $shapes,
    ) {}

    public function getTargets(): array
    {
        return array_map(static fn(string $method): MethodTarget => MethodTarget::exact(
            Arr::class,
            $method,
        ), self::METHODS);
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $array = $invocation->getArgument(0, '$array', 'array')?->type;
        if ($array === null || $invocation->declaringClass !== Arr::class) {
            return null;
        }

        if ($invocation->name === 'get' || $invocation->name === 'pull') {
            return $this->getValue($array, $invocation, $context->codebase);
        }

        $types = [];
        foreach ($array->atomicTypes as $atomicType) {
            $type =
                $atomicType instanceof KeyedArrayType || $atomicType instanceof ListType
                    ? $this->resolve($atomicType, $invocation, $context->codebase)
                    : null;
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return ArrayHelper::unique($types);
    }

    private function resolve(KeyedArrayType|ListType $array, Invocation $invocation, Codebase $codebase): ?Type
    {
        $name = $invocation->name;
        $keys = $invocation->getArgument(1, '$keys', 'keys');
        if ($name === 'only' || $name === 'except') {
            $wanted = $keys === null ? null : ArgumentHelper::getKeys([$keys]);

            if ($wanted === null || $name === 'except' && str_contains(implode('', $wanted), '.')) {
                return null;
            }

            return $name === 'only' ? ShapeHelper::only($array, $wanted) : ShapeHelper::except($array, $wanted);
        }

        $item = ArrayHelper::getItem($array);
        if ($item === null) {
            return null;
        }

        if ($name === 'select') {
            $shape = $keys === null ? null : $this->shapes->select($item, [$keys], $codebase);

            return $shape === null ? null : self::like($array, $shape);
        }

        if ($name === 'keyby') {
            $selected = $this->columns->getSelected($item, $invocation->getArgument(1, '$keyBy', 'keyBy'), $codebase);

            return $selected === null ? null : Type::array($this->columns->getKeyType($selected), $item);
        }

        if ($name === 'pluck') {
            return $this->pluck($item, $invocation, $codebase);
        }

        $depth = $invocation->getArgument(1, '$depth', 'depth');
        $flat = match (true) {
            $name === 'collapse' => ShapeHelper::collapse($item),
            default => ShapeHelper::flatten($item, $depth === null ? INF : $depth->type?->getLiteralInt()),
        };

        return $flat === null ? null : Type::list($flat);
    }

    private function pluck(Type $item, Invocation $invocation, Codebase $codebase): ?Type
    {
        $value = $this->columns->getSelected($item, $invocation->getArgument(1, '$value', 'value'), $codebase);
        $key = $invocation->getArgument(2, '$key', 'key');
        if ($value === null) {
            return null;
        }

        return $key === null
            ? Type::list($value)
            : Type::array($this->columns->getKeyType($this->columns->getSelected($item, $key, $codebase)), $value);
    }

    private function getValue(Type $array, Invocation $invocation, Codebase $codebase): ?Type
    {
        foreach ($array->atomicTypes as $atomicType) {
            $isNull = $atomicType instanceof SimpleAtomicType && $atomicType->kind === SimpleAtomicTypeKind::Null;
            if (!$isNull && !$atomicType instanceof KeyedArrayType && !$atomicType instanceof ListType) {
                return null;
            }
        }

        $path = ArgumentHelper::getPath($invocation->getArgument(1, '$key', 'key'));

        return $path === null || str_contains($path, '*')
            ? null
            : $this->shapes->read($array, $path, $invocation->getArgument(2, '$default', 'default'), $codebase);
    }

    /** The same keys with other items. */
    private static function like(KeyedArrayType|ListType $array, Type $item): Type
    {
        return $array instanceof ListType
            ? Type::list($item)
            : Type::array(ArrayHelper::getKey($array) ?? TypeParser::arrayKey(), $item);
    }
}
