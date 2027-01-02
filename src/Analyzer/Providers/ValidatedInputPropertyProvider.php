<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ColumnHelper;
use Illuminate\Support\ValidatedInput;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

/**
 * Types `$request->safe()->title`.
 */
final class ValidatedInputPropertyProvider implements PropertyTypeProvider
{
    public function __construct(
        private readonly ColumnHelper $columns,
    ) {}

    public function getTargets(): array
    {
        return [PropertyTarget::allProperties(ValidatedInput::class)];
    }

    public function getPropertyType(PropertyTypeProviderContext $context): ?PropertyType
    {
        $input = $context->access->receiverType->atomicTypes[0];
        $data = $input instanceof NamedObjectType ? $input->parameters[0] ?? null : null;
        $type = $data === null ? null : $this->columns->getType($data, $context->access->property, $context->codebase);

        return $type === null ? null : new PropertyType($type);
    }
}
