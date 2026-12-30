<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Validation\Rules;
use CalebDW\MagoLaravel\Validation\RulesReader;
use CalebDW\MagoLaravel\Validation\ShapeBuilder;
use CalebDW\MagoLaravel\Validation\TypeRulesReader;
use Illuminate\Foundation\Http\FormRequest;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\ArrayKey;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;

use function array_filter;
use function array_key_exists;
use function array_map;
use function array_values;
use function count;
use function in_array;
use function is_a;

/**
 * Knows the data that passes the rules of a form request.
 */
final class ValidationHelper
{
    /** @var array<string, Type|null> */
    private array $shapes = [];

    public function __construct(
        private readonly RulesReader $rules,
        private readonly TypeRulesReader $typeRules,
        private readonly ShapeBuilder $builder,
    ) {}

    /** The array `validated()` returns, or null when the rules cannot be read. */
    public function getShape(string $class): ?Type
    {
        if (array_key_exists($class, $this->shapes)) {
            return $this->shapes[$class];
        }

        $rules = is_a($class, FormRequest::class, allow_string: true) ? $this->rules->read($class) : [];

        return $this->shapes[$class] = $this->build($rules);
    }

    /** The data that passes rules like `['title' => 'required']`, or null when they cannot be read. */
    public function getShapeOfRules(Type $rules): ?Type
    {
        return $this->build($this->typeRules->read($rules));
    }

    /** @param list<Rules> $rules */
    private function build(array $rules): ?Type
    {
        $hasFields = array_filter($rules, static fn(Rules $set): bool => $set->fields !== []) !== [];

        return $hasFields ? TypeParser::union(...array_map($this->builder->build(...), $rules)) : null;
    }

    /** The type of `$request->name`, which is null for a field that was not sent. */
    public function getInputType(string $class, string $name): ?Type
    {
        $types = [];
        $isMissing = false;
        foreach ($this->getShape($class)->atomicTypes ?? [] as $shape) {
            $item = $shape instanceof KeyedArrayType ? $this->getItem($shape, $name) : null;
            $isMissing = $isMissing || $item === null || $item->optional;
            if ($item !== null) {
                $types[] = $item->type;
            }
        }

        if ($types === []) {
            return null;
        }

        return $isMissing ? TypeParser::union(Type::null(), ...$types) : TypeParser::union(...$types);
    }

    /**
     * Keeps some keys of a shape.
     *
     * @param list<string> $keys
     */
    public function pick(Type $data, array $keys): ?Type
    {
        return $this->rebuild($data, function (KeyedArrayType $shape) use ($keys): KeyedArrayType {
            $items = [];
            foreach ($keys as $key) {
                $item = $this->getItem($shape, $key);
                $items[] =
                    $item === null && $shape->valueType !== null
                        ? new ArrayItem(
                            new ArrayKey(ArrayKeyKind::String, $key),
                            optional: true,
                            type: $shape->valueType,
                        )
                        : $item;
            }

            $items = array_values(array_filter($items));

            return new KeyedArrayType($items, null, null, $this->hasRequired($items));
        });
    }

    /**
     * Leaves some keys of a shape out.
     *
     * @param list<string> $keys
     */
    public function omit(Type $data, array $keys): ?Type
    {
        return $this->rebuild($data, function (KeyedArrayType $shape) use ($keys): KeyedArrayType {
            $items = array_values(array_filter(
                $shape->knownItems ?? [],
                static fn(ArrayItem $item): bool => !in_array((string) $item->key->value, $keys, strict: true),
            ));

            return new KeyedArrayType($items, $shape->keyType, $shape->valueType, $this->hasRequired($items));
        });
    }

    /**
     * The strings in a list like `['title', 'body']`.
     *
     * @return list<string>|null Null when one of them is not known.
     */
    public function getKeys(?Type $type): ?array
    {
        $list = $type->atomicTypes[0] ?? null;
        if (count($type->atomicTypes ?? []) !== 1) {
            return null;
        }

        $items = match (true) {
            $list instanceof ListType => $list->knownElements,
            $list instanceof KeyedArrayType && $list->valueType === null => $list->knownItems,
            default => null,
        };
        if ($items === null) {
            return null;
        }

        $keys = [];
        foreach ($items as $item) {
            $key = $item->optional ? null : $item->type->getLiteralString();
            if ($key === null) {
                return null;
            }

            $keys[] = $key;
        }

        return $keys;
    }

    /** @param \Closure(KeyedArrayType): KeyedArrayType $change */
    private function rebuild(Type $data, \Closure $change): ?Type
    {
        $types = [];
        foreach ($data->atomicTypes as $shape) {
            if (!$shape instanceof KeyedArrayType || $shape->knownItems === null) {
                return null;
            }

            $types[] = Type::fromAtomic($change($shape));
        }

        return TypeParser::union(...$types);
    }

    private function getItem(KeyedArrayType $shape, string $key): ?ArrayItem
    {
        foreach ($shape->knownItems ?? [] as $item) {
            if ((string) $item->key->value === $key) {
                return $item;
            }
        }

        return null;
    }

    /** @param list<ArrayItem> $items */
    private function hasRequired(array $items): bool
    {
        return array_filter($items, static fn(ArrayItem $item): bool => !$item->optional) !== [];
    }
}
