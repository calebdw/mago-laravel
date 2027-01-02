<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ColumnHelper;
use CalebDW\MagoLaravel\Support\ModelHelper;
use Illuminate\Database\Eloquent\Concerns\HasAttributes;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use ReflectionMethod;
use Throwable;

use function property_exists;
use function str_contains;

/**
 * Types the attributes of a model that are read by a method: `$post->getKey()` and `$post->getOriginal('title')`.
 */
final class ModelAttributeProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ColumnHelper $columns,
        private readonly ModelHelper $models,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([HasAttributes::class, Model::class] as $class) {
            foreach (['getAttribute', 'getOriginal', 'getKey', 'getRouteKey'] as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $types = [];
        foreach ($context->invocation->receiverType->atomicTypes ?? [] as $receiver) {
            $type = $receiver instanceof NamedObjectType
                ? $this->resolve($receiver, $context->invocation, $context->codebase)
                : null;
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    private function resolve(NamedObjectType $receiver, Invocation $invocation, Codebase $codebase): ?Type
    {
        $model = $this->models->getModelInstance($receiver->name);
        if ($model === null || (new ReflectionMethod($model, $invocation->name))->class !== Model::class) {
            return null;
        }

        $attribute = match ($invocation->name) {
            'getkey' => $model->getKeyName(),
            'getroutekey' => self::getRouteKeyName($model),
            default => $invocation->getArgument(0, '$key', 'key')?->type?->getLiteralString(),
        };
        if (
            $attribute === null
            || $attribute === ''
            || str_contains($attribute, '.')
            || property_exists($model, $attribute)
        ) {
            return null;
        }

        // A relation has no original value.
        if ($invocation->name === 'getoriginal' && $model->isRelation($attribute)) {
            return null;
        }

        $type = $this->columns->getType(Type::fromAtomic($receiver), $attribute, $codebase);
        $default = $invocation->name === 'getoriginal' ? $invocation->getArgument(1, '$default', 'default') : null;

        return $type === null || $default === null ? $type : Type::union($type, $default->type ?? Type::mixed());
    }

    /** This is the code of the application, which may count on more than there is during an analysis. */
    private static function getRouteKeyName(Model $model): ?string
    {
        try {
            return $model->getRouteKeyName();
        } catch (Throwable) {
            return null;
        }
    }
}
