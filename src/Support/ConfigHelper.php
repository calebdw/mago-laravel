<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Closure;
use Illuminate\Support\Collection;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\ArrayKey;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\TypeComparator;

use function array_is_list;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_object;
use function is_string;

/**
 * Describes the values in the configuration of the booted application.
 */
final class ConfigHelper
{
    /** Larger arrays, such as translations, are not worth a shape. */
    private const MAX_SHAPE_SIZE = 256;

    public function __construct(
        private readonly Application $application,
    ) {}

    /** The type of a call that returns null, or its default, for a missing key. */
    public function getValueType(Invocation $invocation, TypeComparator $types): ?Type
    {
        $value = $this->find($invocation);
        if ($value === null) {
            return null;
        }

        $default = $invocation->getArgument(1, '$default', 'default');
        if ($default === null) {
            return TypeParser::nullable($value);
        }

        $fallback = $default->type === null || self::isClosure($default->type)
            ? null
            : ShapeHelper::getValue($default->type);
        if ($fallback === null) {
            return null;
        }

        return $types->isContainedBy($fallback, $value) ? $value : Type::union($value, $fallback);
    }

    /** The type of `Config::array()`, which throws for anything but an array. */
    public function getArrayType(Invocation $invocation): ?Type
    {
        $value = $this->find($invocation);

        return $value !== null && $this->isArray($value) ? $value : null;
    }

    public function getCollectionType(Invocation $invocation): ?Type
    {
        return $this->describeCollection($this->read($invocation));
    }

    private function describeCollection(mixed $value): ?Type
    {
        return is_array($value) && $value !== []
            ? Type::namedObject(Collection::class, $this->getKeysType($value), $this->getValuesType($value))
            : null;
    }

    private function find(Invocation $invocation): ?Type
    {
        return $this->describeKnown($this->read($invocation));
    }

    private function describeKnown(mixed $value): ?Type
    {
        return $value === null ? null : $this->describe($value);
    }

    private function read(Invocation $invocation): mixed
    {
        $key = $invocation->getArgument(0, '$key', 'key')?->type?->getLiteralString();

        return $key === null ? null : $this->application->config($key);
    }

    /**
     * Scalars are widened, as their value can differ between environments. The
     * keys of an array are part of the file, so those are kept.
     */
    private function describe(mixed $value): Type
    {
        return match (true) {
            is_string($value) => Type::string(),
            is_bool($value) => Type::bool(),
            is_int($value) => Type::int(),
            is_float($value) => Type::float(),
            is_array($value) => $this->describeArray($value),
            is_object($value) => Type::namedObject($value::class),
            default => Type::mixed(),
        };
    }

    /** @param array<array-key, mixed> $value */
    private function describeArray(array $value): Type
    {
        return match (true) {
            $value === [] => Type::array(TypeParser::arrayKey(), Type::mixed()),
            array_is_list($value) => Type::list($this->getValuesType($value)),
            count($value) > self::MAX_SHAPE_SIZE => Type::array(
                $this->getKeysType($value),
                $this->getValuesType($value),
            ),
            default => Type::fromAtomic(
                new KeyedArrayType(
                    array_map(
                        fn(int|string $key, mixed $item): ArrayItem => new ArrayItem(
                            new ArrayKey(is_int($key) ? ArrayKeyKind::Integer : ArrayKeyKind::String, $key),
                            optional: false,
                            type: $this->describe($item),
                        ),
                        array_keys($value),
                        array_values($value),
                    ),
                    keyType: null,
                    valueType: null,
                    nonEmpty: true,
                ),
            ),
        };
    }

    /** @param non-empty-array<array-key, mixed> $value */
    private function getKeysType(array $value): Type
    {
        return $this->unique(array_map(static fn(int|string $key): Type => is_int($key)
            ? Type::int()
            : Type::string(), array_keys($value)));
    }

    /** @param non-empty-array<array-key, mixed> $value */
    private function getValuesType(array $value): Type
    {
        return $this->unique(array_map($this->describe(...), array_values($value)));
    }

    /** @param list<Type> $types */
    private function unique(array $types): Type
    {
        $unique = [];
        foreach ($types as $type) {
            $unique[$type->encode()] = $type;
        }

        return TypeParser::union(...array_values($unique));
    }

    private function isArray(Type $type): bool
    {
        return $type->atomicTypes[0] instanceof KeyedArrayType || $type->atomicTypes[0] instanceof ListType;
    }

    /** One that does not say what it returns. */
    private static function isClosure(Type $type): bool
    {
        foreach ($type->atomicTypes as $atomicType) {
            if ($atomicType instanceof NamedObjectType && $atomicType->name === Closure::class) {
                return true;
            }
        }

        return false;
    }
}
