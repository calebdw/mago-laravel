<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\CallableType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListElement;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_map;
use function explode;

/**
 * Reads the rules in the type of an array, like the one passed to `$request->validate()`.
 */
final class TypeRulesReader
{
    public function __construct(
        private readonly FieldFactory $fields,
    ) {}

    /** @return list<Rules> One for each array it can be. Empty when one of them is not known. */
    public function read(Type $type): array
    {
        $rules = [];
        foreach ($type->atomicTypes as $array) {
            if (!$array instanceof KeyedArrayType || $array->knownItems === null) {
                return [];
            }

            $fields = [];
            $open = $array->valueType !== null;
            foreach ($array->knownItems as $item) {
                if ($item->key->constant !== null || $item->key->value === null) {
                    $open = true;

                    continue;
                }

                $fields[$item->key->value] = $this->readField($item);
            }

            $rules[] = new Rules($fields, $open);
        }

        return $rules;
    }

    private function readField(ArrayItem $item): Field
    {
        $branches = array_map($this->parse(...), $this->split($item->type));
        if ($item->optional) {
            $branches[] = new RuleTokens();
        }

        return $this->fields->create(...$branches);
    }

    /**
     * Every list of rules the type can be.
     *
     * @return list<list<AtomicType>>
     */
    private function split(Type $type): array
    {
        $branches = [];
        foreach ($type->atomicTypes as $atomicType) {
            $items = $this->getItems($atomicType);
            if ($items === null) {
                $branches[] = [$atomicType];

                continue;
            }

            $lists = [[]];
            foreach ($items as $item) {
                $lists = $this->append($lists, $item);
            }

            $branches = [...$branches, ...$lists];
        }

        return $branches;
    }

    /** @return list<ArrayItem|ListElement>|null */
    private function getItems(AtomicType $type): ?array
    {
        return match (true) {
            $type instanceof ListType => $type->knownElements,
            $type instanceof KeyedArrayType => $type->knownItems,
            default => null,
        };
    }

    /**
     * @param list<list<AtomicType>> $lists
     *
     * @return list<list<AtomicType>>
     */
    private function append(array $lists, ArrayItem|ListElement $item): array
    {
        $next = $item->optional ? $lists : [];
        foreach ($lists as $list) {
            foreach ($item->type->atomicTypes as $rule) {
                $next[] = [...$list, $rule];
            }
        }

        return $next;
    }

    /** @param list<AtomicType> $rules */
    private function parse(array $rules): RuleTokens
    {
        $tokens = new RuleTokens();
        foreach ($rules as $rule) {
            $text = Type::fromAtomic($rule)->getLiteralString();
            if ($text !== null) {
                foreach (explode('|', $text) as $name) {
                    $tokens->add($name);
                }

                continue;
            }

            if ($rule instanceof CallableType) {
                continue;
            }

            $tokens->addObject($rule instanceof NamedObjectType ? $rule->name : null);
        }

        return $tokens;
    }
}
