<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ModelArrayHelper;
use Illuminate\Database\Eloquent\Concerns\HasAttributes;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

/**
 * Types `$post->toArray()` and `$post->attributesToArray()` by the columns of the model.
 */
final class ModelSerializationProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ModelArrayHelper $arrays,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(Model::class, 'toArray'),
            MethodTarget::exact(Model::class, 'attributesToArray'),
            MethodTarget::exact(HasAttributes::class, 'attributesToArray'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $method = $context->invocation->name;
        $types = [];
        foreach ($context->invocation->receiverType->atomicTypes ?? [] as $model) {
            $type = $model instanceof NamedObjectType
                ? $this->arrays->getArray($model->name, $method, $context->codebase)
                : null;
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }
}
