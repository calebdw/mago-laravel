<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;

use function enum_exists;
use function in_array;
use function str_starts_with;

/**
 * Knows what a column holds before any cast, as `$post->getRawOriginal('published_at')` gives a string.
 */
final class StoredTypeHelper
{
    /** The casts that turn a value into what the column holds. Others, like `int`, keep what you assign. */
    private const array WRITTEN = [
        'array',
        'collection',
        'date',
        'datetime',
        'hashed',
        'immutable_date',
        'immutable_datetime',
        'json',
        'json:unicode',
        'object',
    ];

    public function __construct(
        private readonly ModelHelper $models,
        private readonly ModelPropertyHelper $properties,
    ) {}

    /** What the database gives for a column, or null when it is not known. */
    public function getType(string $class, string $column): ?Type
    {
        $type = $this->properties->getStored($class, $column);

        return $type === null || ArrayHelper::isMixed($type) ? null : self::withDatabaseTypes($type);
    }

    /** The same for a model, where a mutator or a cast of the application may have put something else. */
    public function getRaw(string $class, string $column, Codebase $codebase): ?Type
    {
        return $this->isChanged($class, $column, $codebase) ? null : $this->getType($class, $column);
    }

    private function isChanged(string $class, string $column, Codebase $codebase): bool
    {
        if ($codebase->getDeclaringMethod($class, 'set' . Str::studly($column) . 'Attribute') !== null) {
            return true;
        }

        $accessor = $codebase->getDeclaringMethod($class, Str::camel($column));
        foreach ($accessor?->returnType?->type->atomicTypes ?? [] as $atomicType) {
            if ($atomicType instanceof NamedObjectType && $atomicType->name === Attribute::class) {
                return true;
            }
        }

        $cast = (string) ($this->models->getModelInstance($class)?->getCasts()[$column] ?? '');

        return !(
            $cast === ''
            || in_array($cast, self::WRITTEN, strict: true)
            || enum_exists($cast)
            || str_starts_with($cast, 'encrypted')
            || str_starts_with($cast, 'Illuminate\\Database\\Eloquent\\Casts\\')
        );
    }

    /** A database has no booleans, and some give a float as a string. */
    private static function withDatabaseTypes(Type $type): Type
    {
        $types = [];
        foreach ($type->atomicTypes as $atomicType) {
            $types[] = match ($atomicType instanceof ScalarType ? $atomicType->kind : null) {
                ScalarTypeKind::Boolean => Type::union(Type::bool(), Type::int()),
                ScalarTypeKind::Float => Type::union(Type::float(), Type::int(), TypeParser::numericString()),
                default => Type::fromAtomic($atomicType),
            };
        }

        return TypeParser::union(...$types);
    }
}
