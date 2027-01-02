<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ArrayHelper;
use CalebDW\MagoLaravel\Support\ColumnHelper;
use CalebDW\MagoLaravel\Support\DotHelper;
use CalebDW\MagoLaravel\Support\KeyHelper;
use CalebDW\MagoLaravel\Support\ShapeHelper;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Traits\EnumeratesValues;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;

use function is_a;

use const INF;

/**
 * Types the collection methods whose result depends on a column, or on what the items hold.
 */
final class CollectionResultProvider implements MethodReturnTypeProvider
{
    private const array METHODS = [
        'collapse',
        'collapseWithKeys',
        'dot',
        'countBy',
        'duplicates',
        'duplicatesStrict',
        'flatten',
        'keyBy',
        'max',
        'min',
        'select',
        'sum',
        'value',
    ];

    public function __construct(
        private readonly ColumnHelper $columns,
        private readonly ShapeHelper $shapes,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([
            Collection::class,
            EloquentCollection::class,
            Enumerable::class,
            EnumeratesValues::class,
            LazyCollection::class,
        ] as $class) {
            foreach (self::METHODS as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $types = [];
        foreach ($context->invocation->receiverType->atomicTypes ?? [] as $receiver) {
            $type = $receiver instanceof NamedObjectType ? $this->resolve($receiver, $context) : null;
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    private function resolve(NamedObjectType $receiver, ReturnTypeProviderContext $context): ?Type
    {
        $item = ArrayHelper::getItem($receiver);
        if ($item === null) {
            return null;
        }

        $argument = $context->invocation->arguments[0] ?? null;
        $key = ArrayHelper::getKey($receiver) ?? TypeParser::arrayKey();
        // These are no longer models, or have other keys than a collection of models may have.
        $base = is_a($receiver->name, LazyCollection::class, allow_string: true)
            ? LazyCollection::class
            : Collection::class;
        $selected = $this->columns->getSelected($item, $argument, $context->codebase);

        return match ($context->invocation->name) {
            'sum' => $this->getSum($argument === null ? $item : $selected),
            'max', 'min' => $selected === null ? null : TypeParser::nullable($selected),
            'value' => $this->getValue($selected, $context),
            'countby' => $argument !== null && $selected === null
                ? null
                : Type::namedObject($base, KeyHelper::fromValue($selected ?? $item), Type::int()),
            'duplicates', 'duplicatesstrict' => $selected === null ? null : Type::namedObject($base, $key, $selected),
            'keyby' => $selected === null
                ? null
                : Type::namedObject($receiver->name, KeyHelper::fromValue($selected), $item),
            'select' => $this->getSelection($receiver, $key, $item, $context),
            'collapse' => $this->getFlat($base, ShapeHelper::collapse($item)),
            'collapsewithkeys' => $this->getMap($base, self::getInnerKey($item), ShapeHelper::collapse($item)),
            'dot' => $argument === null
                ? $this->getMap($base, ...DotHelper::getDotted($key, $item) ?? [null, null])
                : null,
            'flatten' => $this->getFlat($base, ShapeHelper::flatten(
                $item,
                $argument === null ? INF : $argument->type?->getLiteralInt(),
            )),
            default => null,
        };
    }

    private function getSum(?Type $item): ?Type
    {
        $isInt = true;
        foreach ($item->atomicTypes ?? [] as $atomicType) {
            if ($atomicType instanceof SimpleAtomicType && $atomicType->kind === SimpleAtomicTypeKind::Null) {
                continue;
            }

            $kind = $atomicType instanceof ScalarType ? $atomicType->kind : null;
            if (
                $kind !== ScalarTypeKind::Integer
                && $kind !== ScalarTypeKind::Float
                && $kind !== ScalarTypeKind::String
            ) {
                return null;
            }

            $isInt = $isInt && $kind === ScalarTypeKind::Integer;
        }

        return match (true) {
            $item === null => null,
            $isInt => Type::int(),
            default => Type::union(Type::int(), Type::float()),
        };
    }

    private function getValue(?Type $selected, ReturnTypeProviderContext $context): ?Type
    {
        $default = $context->invocation->getArgument(1, '$default', 'default');

        return (
            $selected === null || $default !== null && $default->type === null
                ? null
                : ArrayHelper::unique([
                    $selected,
                    $default === null ? Type::null() : ShapeHelper::getValue($default->type),
                ])
        );
    }

    private function getSelection(
        NamedObjectType $receiver,
        Type $key,
        Type $item,
        ReturnTypeProviderContext $context,
    ): ?Type {
        $shape = $this->shapes->select($item, $context->invocation->arguments, $context->codebase);

        return $shape === null ? null : Type::namedObject($receiver->name, $key, $shape);
    }

    /** @param class-string $collection */
    private function getFlat(string $collection, ?Type $flat): ?Type
    {
        return $this->getMap($collection, Type::int(), $flat);
    }

    /** @param class-string $collection */
    private function getMap(string $collection, ?Type $key, ?Type $item): ?Type
    {
        return $key === null || $item === null ? null : Type::namedObject($collection, $key, $item);
    }

    private static function getInnerKey(Type $item): ?Type
    {
        $keys = [];
        foreach ($item->atomicTypes as $atomicType) {
            $key = ArrayHelper::getKey($atomicType);
            if ($key === null) {
                return null;
            }

            $keys[] = $key;
        }

        return ArrayHelper::unique($keys);
    }
}
