<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\CastsInboundAttributes;
use Illuminate\Database\Eloquent\Casts\ArrayObject;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Casts\AsEncryptedArrayObject;
use Illuminate\Database\Eloquent\Casts\AsEncryptedCollection;
use Illuminate\Database\Eloquent\Casts\AsEnumArrayObject;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Casts\AsStringable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Stringable as IlluminateStringable;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\EnumType;
use Mago\Sdk\Analyzer\Type\IntegerType;
use Mago\Sdk\Analyzer\Type\IntegerTypeKind;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use stdClass;
use Stringable;
use UnitEnum;

use function enum_exists;
use function explode;
use function is_a;
use function str_starts_with;
use function substr;

final class ModelCastHelper
{
    public function getReadableType(string $cast, Type $originalType, Codebase $codebase): Type
    {
        $enum = $this->parseEnumArgument($cast);
        $cast = $this->parseCast($cast);

        return match ($cast) {
            'int', 'integer', 'timestamp' => $this->isInteger($originalType) ? $originalType : Type::int(),
            'real', 'float', 'double' => Type::float(),
            'decimal' => TypeParser::numericString(),
            'string' => Type::string(),
            'bool', 'boolean' => Type::bool(),
            'object' => TypeParser::plainObject(stdClass::class),
            'array', 'json' => $this->arrayType(),
            'collection', AsCollection::class, AsEncryptedCollection::class => Type::namedObject(
                Collection::class,
                TypeParser::arrayKey(),
                Type::mixed(),
            ),
            'date', 'datetime' => $this->dateType(),
            'immutable_date', 'immutable_datetime' => TypeParser::plainObject(CarbonImmutable::class),
            AsArrayObject::class, AsEncryptedArrayObject::class => Type::namedObject(
                ArrayObject::class,
                TypeParser::arrayKey(),
                Type::mixed(),
            ),
            AsEnumCollection::class => Type::namedObject(Collection::class, TypeParser::arrayKey(), $enum),
            AsEnumArrayObject::class => Type::namedObject(ArrayObject::class, TypeParser::arrayKey(), $enum),
            AsStringable::class => TypeParser::plainObject(IlluminateStringable::class),
            default => $this->getCustomCastType($cast, $originalType, $codebase, writing: false),
        };
    }

    public function getWritableType(string $cast, Type $originalType, Codebase $codebase): Type
    {
        $cast = $this->parseCast($cast);

        return match ($cast) {
            'int', 'integer' => $this->isRestrictedInteger($originalType)
                ? $originalType
                : Type::union(Type::int(), TypeParser::numericString()),
            'timestamp' => $this->isInteger($originalType) ? $originalType : Type::int(),
            'real', 'float', 'double' => Type::float(),
            'decimal' => Type::union(TypeParser::numericString(), Type::float(), Type::int()),
            'string' => Type::string(),
            'bool', 'boolean' => Type::union(
                Type::bool(),
                Type::literalInt(0),
                Type::literalInt(1),
                Type::literalString('0'),
                Type::literalString('1'),
            ),
            'object' => TypeParser::plainObject(stdClass::class),
            'array', 'json' => $this->arrayType(),
            'collection' => Type::namedObject(Collection::class, TypeParser::arrayKey(), Type::mixed()),
            'date', 'datetime', 'immutable_date', 'immutable_datetime' => $this->dateWritableType(),
            AsArrayObject::class,
            AsCollection::class,
            AsEncryptedArrayObject::class,
            AsEncryptedCollection::class,
            AsEnumArrayObject::class,
            AsEnumCollection::class,
                => Type::mixed(),
            AsStringable::class => Type::union(Type::string(), TypeParser::plainObject(Stringable::class)),
            default => $this->getCustomCastType($cast, $originalType, $codebase, writing: true),
        };
    }

    public function dateType(): Type
    {
        return TypeParser::plainObject(Date::now()::class);
    }

    public function dateWritableType(): Type
    {
        return Type::union(
            TypeParser::plainObject(DateTimeInterface::class),
            Type::string(),
            Type::int(),
            Type::float(),
        );
    }

    private function arrayType(): Type
    {
        return Type::array(TypeParser::arrayKey(), Type::mixed());
    }

    private function getCustomCastType(string $cast, Type $originalType, Codebase $codebase, bool $writing): Type
    {
        if (enum_exists($cast)) {
            return Type::fromAtomic(new EnumType($cast));
        }

        if (is_a($cast, Castable::class, true)) {
            $types = [];
            foreach ($codebase->getMethod($cast, 'castUsing')?->returnType?->type->atomicTypes ?? [] as $caster) {
                $type = $caster instanceof NamedObjectType
                    ? $this->getCasterType($caster->name, $originalType, $codebase, $writing)
                    : null;

                if ($type !== null) {
                    $types[] = $type;
                }
            }

            return TypeParser::union(...$types);
        }

        return (
            $this->getCasterType($cast, $originalType, $codebase, $writing)
            ?? ($codebase->classLikeExists($cast) ? Type::mixed() : $originalType)
        );
    }

    private function getCasterType(string $caster, Type $originalType, Codebase $codebase, bool $writing): ?Type
    {
        $inbound = is_a($caster, CastsInboundAttributes::class, true);
        if (!$inbound && !is_a($caster, CastsAttributes::class, true)) {
            return null;
        }

        if (!$writing) {
            return $inbound ? $originalType : $codebase->getMethod($caster, 'get')?->returnType?->type ?? Type::mixed();
        }

        foreach ($codebase->getMethod($caster, 'set')->parameters ?? [] as $parameter) {
            if ($parameter->name === '$value') {
                return $parameter->type?->type ?? Type::mixed();
            }
        }

        return Type::mixed();
    }

    private function isInteger(Type $type): bool
    {
        foreach ($type->atomicTypes as $atomicType) {
            if (!$atomicType instanceof ScalarType || $atomicType->kind !== ScalarTypeKind::Integer) {
                return false;
            }
        }

        return true;
    }

    private function isRestrictedInteger(Type $type): bool
    {
        if (!$this->isInteger($type)) {
            return false;
        }

        foreach ($type->atomicTypes as $atomicType) {
            if (
                $atomicType instanceof ScalarType
                && $atomicType->refinement instanceof IntegerType
                && $atomicType->refinement->kind !== IntegerTypeKind::General
            ) {
                return true;
            }
        }

        return false;
    }

    private function parseEnumArgument(string $cast): Type
    {
        $enum = explode(',', explode(':', $cast, limit: 2)[1] ?? '')[0];

        return enum_exists($enum) ? Type::fromAtomic(new EnumType($enum)) : Type::namedObject(UnitEnum::class);
    }

    private function parseCast(string $cast): string
    {
        if (str_starts_with($cast, 'encrypted:')) {
            $cast = substr($cast, 10);
        }

        return explode(':', $cast)[0];
    }
}
