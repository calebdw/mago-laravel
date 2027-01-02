<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\EnumType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use ReflectionMethod;
use Throwable;

use function array_filter;
use function array_key_exists;
use function array_unique;
use function array_values;
use function class_exists;
use function enum_exists;
use function explode;
use function in_array;
use function is_a;
use function method_exists;
use function str_starts_with;

/**
 * Knows what `$post->toArray()` makes of the columns of a model: a date becomes a string, an enum its value.
 */
final class ModelArrayHelper
{
    /** What a model may replace, after which its columns say nothing about the array. */
    private const METHODS = ['attributesToArray', 'getAppends', 'getHidden', 'getVisible', 'getArrayableItems'];

    /** @var array<string, Type|null> */
    private array $arrays = [];

    public function __construct(
        private readonly ModelHelper $models,
        private readonly ModelPropertyHelper $properties,
    ) {}

    /** @param string $method Either `toArray` or `attributesToArray`, in any case. */
    public function getArray(string $class, string $method, Codebase $codebase): ?Type
    {
        $model = $this->models->getModelInstance($class);
        if ($model === null || (new ReflectionMethod($model, $method))->class !== Model::class) {
            return null;
        }

        return array_key_exists($class, $this->arrays)
            ? $this->arrays[$class]
            : ($this->arrays[$class] = $this->build($model, $codebase));
    }

    private function build(Model $model, Codebase $codebase): ?Type
    {
        foreach (self::METHODS as $method) {
            if ((new ReflectionMethod($model, $method))->class !== Model::class) {
                return null;
            }
        }

        try {
            $names = self::getVisible($model, $this->properties->getColumnNames($model));
            $mutated = $model->getMutatedAttributes();
            $casts = $model->getCasts();
        } catch (Throwable) {
            return null;
        }

        $items = [];
        foreach ($names as $name) {
            $type = in_array($name, $mutated, strict: true)
                ? $this->getMutated($model, $name, $codebase)
                : $this->getCast($model, $name, (string) ($casts[$name] ?? ''), $codebase);
            if ($type !== null) {
                $items[] = new ArrayItem(ArrayHelper::createKey($name), optional: true, type: $type);
            }
        }

        // Any attribute may not have been selected, and relations and counts are in there as well.
        return $items === []
            ? null
            : Type::fromAtomic(new KeyedArrayType($items, Type::string(), Type::mixed(), nonEmpty: false));
    }

    /**
     * @param list<string> $columns
     *
     * @return list<string>
     */
    private static function getVisible(Model $model, array $columns): array
    {
        /** @var list<string> $appends */
        $appends = array_values($model->getAppends());
        $visible = $model->getVisible();
        $hidden = $model->getHidden();

        return array_values(array_unique(array_filter(
            [...$columns, ...$appends],
            static fn(string $name): bool => (
                ($visible === [] || in_array($name, $visible, strict: true))
                && !in_array($name, $hidden, strict: true)
            ),
        )));
    }

    private function getMutated(Model $model, string $name, Codebase $codebase): ?Type
    {
        $type = $this->properties->getAccessor($model::class, $name, $codebase)?->readType;
        $isLegacy = $model->hasGetMutator($name);

        return $type === null || $model->hasCast($name) && self::isClassCast($model->getCasts()[$name])
            ? null
            : self::map($type, static fn(AtomicType $value): Type => $isLegacy && self::isDate($value)
                ? Type::fromAtomic($value)
                : self::serialize($value, $model, $codebase));
    }

    private function getCast(Model $model, string $name, string $cast, Codebase $codebase): ?Type
    {
        $type = $this->properties->getColumn($model::class, $name, $codebase)?->readType;
        if ($type === null) {
            return null;
        }

        $class = explode(':', $cast)[0];
        if (self::isClassCast($cast) && !str_starts_with($class, 'Illuminate\\')) {
            if (is_a($class, Castable::class, allow_string: true) || method_exists($class, 'serialize')) {
                return null;
            }

            return self::map($type, static fn(AtomicType $value): Type => $value instanceof EnumType
                ? Type::fromAtomic($value)
                : self::serialize($value, $model, $codebase));
        }

        return self::map($type, static fn(AtomicType $value): Type => self::serialize($value, $model, $codebase));
    }

    private static function isClassCast(mixed $cast): bool
    {
        $class = explode(':', (string) $cast)[0];

        return class_exists($class) && !enum_exists($class);
    }

    /** @param \Closure(AtomicType): Type $serialize */
    private static function map(Type $type, \Closure $serialize): Type
    {
        $types = [];
        foreach ($type->atomicTypes as $value) {
            $types[] = $serialize($value);
        }

        return ArrayHelper::unique($types) ?? Type::mixed();
    }

    private static function serialize(AtomicType $value, Model $model, Codebase $codebase): Type
    {
        return match (true) {
            self::isDate($value) => self::getDate($model, $codebase),
            $value instanceof EnumType => $codebase->getEnum($value->name)->enumType ?? Type::string(),
            $value instanceof NamedObjectType && is_a($value->name, Arrayable::class, allow_string: true)
                => Type::array(TypeParser::arrayKey(), Type::mixed()),
            default => Type::fromAtomic($value),
        };
    }

    private static function getDate(Model $model, Codebase $codebase): Type
    {
        $method = $codebase->getDeclaringMethod($model::class, 'serializeDate');

        return $method->returnType->type ?? Type::string();
    }

    private static function isDate(AtomicType $value): bool
    {
        return $value instanceof NamedObjectType && is_a($value->name, DateTimeInterface::class, allow_string: true);
    }
}
