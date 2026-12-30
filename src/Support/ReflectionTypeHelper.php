<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

use function array_map;
use function class_exists;
use function interface_exists;
use function is_a;
use function strtolower;

/**
 * Converts the types PHP's reflection reports.
 */
final class ReflectionTypeHelper
{
    /** @param Type $static What `static`, `self` and `$this` stand for. */
    public function convert(?ReflectionType $type, Type $static): Type
    {
        return match (true) {
            $type instanceof ReflectionUnionType => TypeParser::union(...array_map(
                fn(ReflectionType $member): Type => $this->convert($member, $static),
                $type->getTypes(),
            )),
            $type instanceof ReflectionNamedType => $this->convertNamed($type, $static),
            // One of an intersection's classes is better than none.
            $type instanceof ReflectionIntersectionType => $this->convert($type->getTypes()[0], $static),
            default => Type::mixed(),
        };
    }

    private function convertNamed(ReflectionNamedType $type, Type $static): Type
    {
        $name = $type->getName();
        $converted = match (strtolower($name)) {
            'static', 'self' => $static,
            'int' => Type::int(),
            'float' => Type::float(),
            'string' => Type::string(),
            'bool' => Type::bool(),
            'true' => Type::true(),
            'false' => Type::false(),
            'null' => Type::null(),
            'void' => Type::void(),
            'never' => Type::never(),
            'object' => Type::object(),
            'array' => Type::array(TypeParser::arrayKey(), Type::mixed()),
            'iterable', 'callable', 'mixed' => Type::mixed(),
            default => $this->isInstance($static, $name) ? $static : Type::namedObject($name),
        };

        return $type->allowsNull() && $name !== 'mixed' && $name !== 'null'
            ? TypeParser::nullable($converted)
            : $converted;
    }

    /** The type at hand knows its templates, while a native type never does. */
    private function isInstance(Type $type, string $class): bool
    {
        $atomicType = $type->atomicTypes[0];

        return (
            $atomicType instanceof NamedObjectType
            && (class_exists($class) || interface_exists($class))
            && is_a($atomicType->name, $class, allow_string: true)
        );
    }
}
