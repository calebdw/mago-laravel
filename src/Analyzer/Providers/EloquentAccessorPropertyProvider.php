<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\Visibility;

use function count;
use function lcfirst;
use function str_replace;
use function strcasecmp;
use function ucwords;

final class EloquentAccessorPropertyProvider implements PropertyTypeProvider
{
    private const ATTRIBUTE = 'Illuminate\\Database\\Eloquent\\Casts\\Attribute';
    private const MODEL = 'Illuminate\\Database\\Eloquent\\Model';

    public function getTargets(): array
    {
        return [PropertyTarget::allProperties(self::MODEL)];
    }

    public function getPropertyType(PropertyTypeProviderContext $context): ?PropertyType
    {
        $method = $context->codebase->getDeclaringMethod(
            $context->access->class,
            self::camel($context->access->property),
        );

        if ($method === null || $method->visibility !== Visibility::Protected || $method->static) {
            return null;
        }

        foreach ($method->returnType?->type->atomicTypes ?? [] as $atomicType) {
            if (
                !$atomicType instanceof NamedObjectType
                || strcasecmp($atomicType->name, self::ATTRIBUTE) !== 0
                || $atomicType->parameters === null
                || count($atomicType->parameters) !== 2
            ) {
                continue;
            }

            $parameters = $atomicType->parameters;
            $readType = self::unlessNever($parameters[0], $context);
            $writeType = self::unlessNever($parameters[1], $context);

            if ($readType === null && $writeType === null) {
                return null;
            }

            return new PropertyType($readType, $writeType);
        }

        return null;
    }

    private static function camel(string $value): string
    {
        $words = str_replace(search: ['-', '_'], replace: ' ', subject: $value);

        return lcfirst(str_replace(search: ' ', replace: '', subject: ucwords($words)));
    }

    private static function unlessNever(Type $type, PropertyTypeProviderContext $context): ?Type
    {
        return self::isNever($type) || $context->types->equals($type, Type::never()) ? null : $type;
    }

    private static function isNever(Type $type): bool
    {
        if (count($type->atomicTypes) !== 1) {
            return false;
        }

        $atomicType = $type->atomicTypes[0];

        return $atomicType instanceof SimpleAtomicType && $atomicType->kind === SimpleAtomicTypeKind::Never;
    }
}
