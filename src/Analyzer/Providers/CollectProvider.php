<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Support\Collection;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\IntegerType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\ScalarType;

use function array_values;
use function count;
use function serialize;

/**
 * Gives `collect(['a', 'b'])` the key `int`, which any other collection of that kind has.
 */
final class CollectProvider implements FunctionReturnTypeProvider
{
    public function getTargets(): array
    {
        return [FunctionTarget::exact('collect')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $types = $context->invocation->getArgument(0, '$value', 'value')?->type->atomicTypes ?? [];
        $array = $types[0] ?? null;
        if (count($types) !== 1) {
            return null;
        }

        $item = match (true) {
            $array instanceof ListType => $this->getItem($array),
            $array instanceof KeyedArrayType && ($array->knownItems ?? []) === [] && $this->isInt($array->keyType)
                => $array->valueType,
            default => null,
        };

        return $item === null ? null : Type::namedObject(Collection::class, Type::int(), $item);
    }

    private function getItem(ListType $list): Type
    {
        $items = [];
        foreach ($list->knownElements ?? [] as $element) {
            foreach ($element->type->atomicTypes as $type) {
                $items[serialize($type)] = Type::fromAtomic($type);
            }
        }

        return $items === [] ? $list->elementType : TypeParser::union(...array_values($items));
    }

    private function isInt(?Type $key): bool
    {
        $type = count($key->atomicTypes ?? []) === 1 ? $key?->atomicTypes[0] : null;

        return $type instanceof ScalarType && $type->refinement instanceof IntegerType;
    }
}
