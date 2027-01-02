<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ArrayHelper;
use CalebDW\MagoLaravel\Support\ColumnHelper;
use CalebDW\MagoLaravel\Support\KeyHelper;
use CalebDW\MagoLaravel\Support\LiteralHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_reverse;
use function count;
use function is_a;

/**
 * Types `$orders->groupBy('status')`, and the nested groups of `groupBy(['status', 'year'])`.
 */
final class CollectionGroupProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ColumnHelper $columns,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(Collection::class, 'groupBy'),
            MethodTarget::exact(Enumerable::class, 'groupBy'),
            MethodTarget::exact(LazyCollection::class, 'groupBy'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $argument = $context->invocation->getArgument(0, '$groupBy', 'groupBy');
        $types = [];
        foreach ($context->invocation->receiverType->atomicTypes ?? [] as $receiver) {
            $item = ArrayHelper::getItem($receiver);
            if ($item === null || !$receiver instanceof NamedObjectType) {
                return null;
            }

            $selected = $this->columns->getSelected($item, $argument, $context->codebase);
            $groups = $this->getGroups(
                $receiver,
                $item,
                $selected === null
                    ? $this->getGroupKeys($item, $argument?->type, $context->codebase)
                    : [KeyHelper::fromValue($selected)],
                $context->invocation,
            );
            if ($groups === null) {
                return null;
            }

            $types[] = $groups;
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    /**
     * The keys of each level in `groupBy(['name', 'age'])`.
     *
     * @return list<Type>
     */
    private function getGroupKeys(Type $item, ?Type $groups, Codebase $codebase): array
    {
        $keys = [];
        foreach (LiteralHelper::getList($groups) ?? [] as $column) {
            $keys[] = KeyHelper::fromValue($this->columns->getType($item, $column, $codebase));
        }

        return $keys;
    }

    /** @param list<Type> $keys */
    private function getGroups(NamedObjectType $receiver, Type $item, array $keys, Invocation $invocation): ?Type
    {
        $collection = is_a($receiver->name, LazyCollection::class, allow_string: true)
            ? Collection::class
            : $receiver->name;
        $preserve = $invocation->getArgument(1, '$preserveKeys', 'preserveKeys');
        $group = Type::namedObject(
            $collection,
            match ($preserve === null ? false : $preserve->type?->getLiteralBool()) {
                false => Type::int(),
                true => ArrayHelper::getKey($receiver) ?? TypeParser::arrayKey(),
                null => TypeParser::arrayKey(),
            },
            $item,
        );
        foreach (array_reverse($keys) as $level => $key) {
            $group = Type::namedObject($level === (count($keys) - 1) ? $receiver->name : $collection, $key, $group);
        }

        return $keys === [] ? null : $group;
    }
}
