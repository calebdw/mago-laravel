<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ArrayHelper;
use CalebDW\MagoLaravel\Support\ModelResourceHelper;
use Illuminate\Database\Eloquent\Concerns\TransformsToResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Traits\TransformsToResourceCollection;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use ReflectionClass;
use ReflectionMethod;

use function class_exists;
use function count;
use function is_a;
use function method_exists;

/**
 * Types `$post->toResource()` and `$posts->toResourceCollection()` by the resource Laravel finds for the model.
 */
final class ModelResourceProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ModelResourceHelper $resources,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(TransformsToResource::class, 'toResource'),
            MethodTarget::exact(TransformsToResourceCollection::class, 'toResourceCollection'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $argument = $context->invocation->getArgument(0, '$resourceClass', 'resourceClass');
        $given = $argument?->type?->getLiteralClassString() ?? $argument?->type?->getLiteralString();
        if ($argument !== null && ($given === null || !is_a($given, JsonResource::class, allow_string: true))) {
            return null;
        }

        $types = [];
        foreach ($context->invocation->receiverType->atomicTypes ?? [] as $receiver) {
            $type = match (true) {
                !$receiver instanceof NamedObjectType || !self::isOriginal($receiver->name, $context->invocation->name)
                    => null,
                $context->invocation->name === 'toresource' => $this->getResource($receiver, $given),
                default => $this->getCollection($receiver, $given),
            };
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    /** A trait leaves no trace in a class that has its own version of the method. */
    private static function isOriginal(string $class, string $method): bool
    {
        $trait = $method === 'toresource' ? TransformsToResource::class : TransformsToResourceCollection::class;

        return (
            class_exists($class)
            && method_exists($class, $method)
            && (new ReflectionMethod($class, $method))->getFileName() === (new ReflectionClass($trait))->getFileName()
        );
    }

    private function getResource(NamedObjectType $model, ?string $given): ?Type
    {
        $resource = $given ?? $this->resources->getResource($model->name);

        return $resource === null ? null : TypeParser::plainObject($resource);
    }

    private function getCollection(NamedObjectType $models, ?string $given): ?Type
    {
        $resource = $given;
        if ($resource === null) {
            // A paginator has its items in the same place as a collection.
            $items = ArrayHelper::getItem($models)->atomicTypes ?? $models->parameters[1]->atomicTypes ?? [];
            $model = $items[0] ?? null;
            if (count($items) !== 1 || !$model instanceof NamedObjectType) {
                return null;
            }

            $own = $this->resources->getCollection($model->name);
            if ($own !== null) {
                return TypeParser::plainObject($own);
            }

            $resource = $this->resources->getResource($model->name);
        }

        return $resource === null
            ? null
            : Type::namedObject(AnonymousResourceCollection::class, Type::int(), TypeParser::plainObject($resource));
    }
}
