<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ColumnHelper;
use CalebDW\MagoLaravel\Support\LiteralHelper;
use CalebDW\MagoLaravel\Support\ResourceHelper;
use Illuminate\Database\Eloquent\Concerns\HasAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Mago\Sdk\Analyzer\Argument;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\ArrayKey;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_map;
use function array_values;
use function count;
use function is_a;
use function str_contains;

/**
 * Types the arrays a model is turned into: `$post->only(['id', 'title'])`, and
 * `parent::toArray()` in the resource of a model.
 */
final class ModelArrayProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ColumnHelper $columns,
        private readonly ResourceHelper $resources,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(HasAttributes::class, 'only'),
            MethodTarget::exact(JsonResource::class, 'toArray'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $atomicTypes = $invocation->receiverType->atomicTypes ?? [];
        $receiver = $atomicTypes[0] ?? null;
        if (count($atomicTypes) !== 1 || !$receiver instanceof NamedObjectType) {
            return null;
        }

        return $invocation->name === 'only'
            ? $this->pick($this->getModel($receiver->name, $context->codebase), $invocation, $context->codebase)
            : $this->getResourceArray($receiver->name, $context->codebase);
    }

    private function getModel(string $class, Codebase $codebase): Type
    {
        $wrapped = is_a($class, JsonResource::class, allow_string: true)
            ? $this->resources->getWrapped($class, $codebase)
            : [];

        return TypeParser::plainObject($wrapped[0] ?? $class);
    }

    private function getResourceArray(string $class, Codebase $codebase): ?Type
    {
        $wrapped = $this->resources->getWrapped($class, $codebase);
        foreach ($wrapped as $candidate) {
            if (!is_a($candidate, Model::class, allow_string: true)) {
                return null;
            }
        }

        return $wrapped === [] ? null : Type::array(Type::string(), Type::mixed());
    }

    private function pick(Type $model, Invocation $invocation, Codebase $codebase): ?Type
    {
        $first = $invocation->arguments[0]->type ?? null;
        $list = $first->atomicTypes[0] ?? null;
        $keys =
            $list instanceof ListType || $list instanceof KeyedArrayType
                ? LiteralHelper::getList($first)
                : array_map(
                    static fn(Argument $argument): ?string => $argument->type?->getLiteralString(),
                    $invocation->arguments,
                );

        $items = [];
        foreach ($keys ?? [] as $key) {
            if ($key === null || str_contains($key, '.')) {
                return null;
            }

            $items[$key] = new ArrayItem(
                new ArrayKey(ArrayKeyKind::String, $key),
                optional: false,
                type: $this->columns->getType($model, $key, $codebase) ?? Type::mixed(),
            );
        }

        return $items === []
            ? null
            : Type::fromAtomic(new KeyedArrayType(array_values($items), null, null, nonEmpty: true));
    }
}
