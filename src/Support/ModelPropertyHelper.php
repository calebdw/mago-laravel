<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Schema\Column;
use CalebDW\MagoLaravel\Schema\ModelSchema;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\Visibility;

use function array_keys;
use function array_map;
use function count;
use function in_array;
use function method_exists;
use function strcasecmp;
use function strval;

final class ModelPropertyHelper
{
    public function __construct(
        private readonly ModelHelper $modelHelper,
        private readonly ModelSchema $modelSchema,
        private readonly ModelCastHelper $castHelper,
    ) {}

    public function getAccessor(string $class, string $property, Codebase $codebase): ?PropertyType
    {
        $method = $codebase->getDeclaringMethod($class, Str::camel($property));

        if ($method !== null && $method->visibility === Visibility::Protected && !$method->static) {
            foreach ($method->returnType?->type->atomicTypes ?? [] as $atomicType) {
                if ($atomicType instanceof NamedObjectType && strcasecmp($atomicType->name, Attribute::class) === 0) {
                    return $this->getAttributeType($class, $property, $atomicType, $codebase);
                }
            }
        }

        $legacy = $codebase->getDeclaringMethod($class, 'get' . Str::studly($property) . 'Attribute');
        if ($legacy === null) {
            return null;
        }

        $type = $legacy->returnType?->type ?? Type::mixed();

        return new PropertyType($type, $type);
    }

    /** @return list<string> */
    public function getColumnNames(Model $model): array
    {
        return (
            $this->modelSchema->hasModelTable($model)
                ? array_map(strval(...), array_keys($this->modelSchema->getModelTable($model)->columns))
                : []
        );
    }

    public function getColumn(string $class, string $property, Codebase $codebase): ?PropertyType
    {
        $model = $this->modelHelper->getModelInstance($class);
        if ($model === null) {
            return null;
        }

        if (!$this->modelSchema->hasModelColumn($model, $property)) {
            if ($property !== $model->getKeyName()) {
                return null;
            }

            // The key is always there, even when no migration declares it.
            $type = TypeParser::parse($model->getKeyType());

            return new PropertyType($type, $type);
        }

        $column = $this->modelSchema->getModelColumn($model, $property);
        $readable = $this->getColumnType($column, $column->readableType);
        $writable = $this->getColumnType($column, $column->writeableType);
        $cast = $model->getCasts()[$property] ?? null;
        $isDate = $this->isDate($model, $property);

        if ($cast !== null) {
            $readable = $this->castHelper->getReadableType($cast, $readable, $codebase);
            $writable = $this->castHelper->getWritableType($cast, $writable, $codebase);
        } elseif ($isDate) {
            $readable = DateHelper::getType();
        }

        $writable = match (true) {
            $isDate => $this->castHelper->dateWritableType(),
            $cast === null => self::addConverted($writable),
            default => $writable,
        };

        return $column->nullable
            ? new PropertyType(TypeParser::nullable($readable), TypeParser::nullable($writable))
            : new PropertyType($readable, $writable);
    }

    /** Laravel turns dates into strings and booleans into numbers on their way to the database. */
    private static function addConverted(Type $type): Type
    {
        $types = [$type];
        foreach ($type->atomicTypes as $atomicType) {
            $added = match ($atomicType instanceof ScalarType ? $atomicType->kind : null) {
                // The options of an enum column are all there is.
                ScalarTypeKind::String => Type::fromAtomic($atomicType)->getLiteralString() === null
                    ? Type::namedObject(DateTimeInterface::class)
                    : null,
                ScalarTypeKind::Integer => Type::bool(),
                ScalarTypeKind::Boolean => Type::int(),
                default => null,
            };
            if ($added !== null) {
                $types[] = $added;
            }
        }

        return TypeParser::union(...$types);
    }

    /** What the database holds for a column, before any cast. */
    public function getStored(string $class, string $property): ?Type
    {
        $model = $this->modelHelper->getModelInstance($class);
        if ($model === null || !$this->modelSchema->hasModelColumn($model, $property)) {
            return null;
        }

        $column = $this->modelSchema->getModelColumn($model, $property);
        $type = $this->getColumnType($column, $column->readableType);

        return $column->nullable ? TypeParser::nullable($type) : $type;
    }

    private function getAttributeType(
        string $class,
        string $property,
        NamedObjectType $attribute,
        Codebase $codebase,
    ): PropertyType {
        $readable = $attribute->parameters[0] ?? Type::mixed();
        $writable = $attribute->parameters[1] ?? Type::mixed();

        if (!$this->isNever($readable) && !$this->isNever($writable)) {
            return new PropertyType($readable, $writable);
        }

        // Laravel falls back to the raw attribute for the side an accessor
        // leaves undefined, so that side has the type of the column.
        $column = $this->getColumn($class, $property, $codebase);

        return new PropertyType(
            $this->isNever($readable) ? $column->readType ?? Type::mixed() : $readable,
            $this->isNever($writable) ? $column?->writeType : $writable,
        );
    }

    private function getColumnType(Column $column, string $type): Type
    {
        if (!in_array($type, ['enum', 'set'], true)) {
            return TypeParser::parse($type);
        }

        return (
            $column->options === null || $column->options === []
                ? Type::string()
                : TypeParser::union(...array_map(Type::literalString(...), $column->options))
        );
    }

    private function isDate(Model $model, string $property): bool
    {
        return (
            in_array($property, $model->getDates(), true)
            || method_exists($model, 'getDeletedAtColumn')
            && $model->getDeletedAtColumn() === $property
        );
    }

    private function isNever(Type $type): bool
    {
        return (
            count($type->atomicTypes) === 1
            && $type->atomicTypes[0] instanceof SimpleAtomicType
            && $type->atomicTypes[0]->kind === SimpleAtomicTypeKind::Never
        );
    }
}
