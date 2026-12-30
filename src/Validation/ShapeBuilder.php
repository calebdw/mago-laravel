<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\ArrayKey;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\MixedType;

use function array_is_list;
use function array_key_exists;
use function count;
use function explode;
use function is_int;

/**
 * Builds the array `validated()` returns.
 */
final class ShapeBuilder
{
    public function build(Rules $rules): Type
    {
        return $this->buildShape($rules->fields, $rules->open)->type;
    }

    /** @param array<array-key, Field> $fields */
    private function buildShape(array $fields, bool $open): Shape
    {
        /** @var array<array-key, array<array-key, Field>> $groups */
        $groups = [];
        foreach ($fields as $path => $field) {
            $parts = explode('.', (string) $path, limit: 2);
            $groups[$parts[0]][$parts[1] ?? ''] = $field;
        }

        $allKeepParent = true;
        $keepsList = array_is_list($groups);
        if (array_key_exists('*', $groups)) {
            $item = $this->buildGroup($groups['*'], $open, isWildcard: true);
            if (count($groups) === 1) {
                return new Shape(
                    type: Type::array(TypeParser::arrayKey(), $item->type),
                    item: $item->type,
                    allKeepParent: $item->keepsParent,
                    keepsList: $item->keptWhenSent,
                );
            }

            $allKeepParent = $item->keepsParent;
            unset($groups['*']);
        }

        $anyKept = false;
        $items = [];
        foreach ($groups as $key => $entries) {
            $group = $this->buildGroup($entries, $open);
            $anyKept = $anyKept || $group->kept;
            $allKeepParent = $allKeepParent && $group->keepsParent;
            $keepsList = $keepsList && $group->keptWhenSent;
            $items[] = new ArrayItem(
                new ArrayKey(is_int($key) ? ArrayKeyKind::Integer : ArrayKeyKind::String, $key),
                !$group->kept,
                $group->type,
            );
        }

        return new Shape(
            type: Type::fromAtomic(
                new KeyedArrayType($items, $open ? Type::string() : null, $open ? Type::mixed() : null, $anyKept),
            ),
            anyKept: $anyKept,
            allKeepParent: $allKeepParent,
            keepsList: $keepsList,
        );
    }

    /**
     * Laravel drops an array that has rules for its children, and builds it
     * again from the children that are left. So a child that is not sent can
     * take the array with it. One that is excluded does not: its rules are gone
     * as well.
     *
     * @param array<array-key, Field> $entries Keyed by the rest of the path.
     */
    private function buildGroup(array $entries, bool $open, bool $isWildcard = false): Group
    {
        $own = $entries[''] ?? null;
        unset($entries['']);
        if ($own === null) {
            $shape = $this->buildShape($entries, $open);

            return new Group(
                type: $shape->type,
                kept: $shape->anyKept,
                keptWhenSent: $shape->anyKept,
                keepsParent: $shape->anyKept || $shape->allKeepParent,
            );
        }

        $shape = $entries === [] ? new Shape($own->type) : $this->buildShape($entries, $open);
        $type = $entries === [] ? $own->type : $this->mergeParent($own, $shape);
        $keptWhenSent = $shape->anyKept || !$own->strippable || $shape->allKeepParent;
        $kept = $shape->anyKept || $own->required && $keptWhenSent;

        return new Group(
            type: $own->nullable ? TypeParser::nullable($type) : $type,
            kept: $kept && !$own->excludable,
            keptWhenSent: $keptWhenSent && !$own->excludable,
            // The rules of a `*` say nothing about whether its array was sent.
            keepsParent: $isWildcard ? $keptWhenSent : $kept,
        );
    }

    /**
     * The rules of the children only apply to an array. A parent that takes
     * other values keeps them, unless one of the children has to be there.
     */
    private function mergeParent(Field $parent, Shape $shape): Type
    {
        $others = [];
        $isList = true;
        foreach ($parent->type->atomicTypes as $atomicType) {
            if ($atomicType instanceof MixedType) {
                return $shape->type;
            }

            $isList = $isList && $atomicType instanceof ListType;
            if (!$atomicType instanceof ListType && !$atomicType instanceof KeyedArrayType) {
                $others[] = Type::fromAtomic($atomicType);
            }
        }

        $type =
            $isList && $shape->item !== null && ($shape->keepsList || !$parent->strippable)
                ? Type::list($shape->item)
                : $shape->type;

        return match (true) {
            $shape->anyKept || $others === [] => $type,
            count($others) === count($parent->type->atomicTypes) => $parent->type,
            default => TypeParser::union($type, ...$others),
        };
    }
}
