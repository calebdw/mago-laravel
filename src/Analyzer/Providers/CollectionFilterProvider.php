<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Traits\EnumeratesValues;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;

use function count;
use function preg_match;

/**
 * Drops what `$names->filter()` and `$names->whereNotNull()` leave out.
 */
final class CollectionFilterProvider implements MethodReturnTypeProvider
{
    private const string NOT_NULL = '/^(?:static\s+)?fn\s*\([^$()]*(\$\w+)\)(?:\s*:\s*bool)?\s*=>\s*(?:\1\s*!==\s*null|null\s*!==\s*\1|\(bool\)\s*\1)$/';

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(Collection::class, 'filter'),
            MethodTarget::exact(LazyCollection::class, 'filter'),
            MethodTarget::exact(Enumerable::class, 'filter'),
            MethodTarget::exact(Enumerable::class, 'whereNotNull'),
            MethodTarget::exact(EnumeratesValues::class, 'whereNotNull'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $receivers = $context->invocation->receiverType->atomicTypes ?? [];
        $receiver = $receivers[0] ?? null;
        if (
            count($receivers) !== 1
            || !$receiver instanceof NamedObjectType
            || count($receiver->parameters ?? []) !== 2
            || !$this->isCheck($context)
        ) {
            return null;
        }

        [$key, $value] = $receiver->parameters;
        $dropsFalse = $context->invocation->name === 'filter' && $context->invocation->arguments === [];
        $kept = [];
        foreach ($value->atomicTypes as $type) {
            $isDropped =
                $type instanceof SimpleAtomicType && $type->kind === SimpleAtomicTypeKind::Null
                || $dropsFalse && $type instanceof ScalarType && $type->refinement === false;
            if (!$isDropped) {
                $kept[] = Type::fromAtomic($type);
            }
        }

        return $kept === [] || count($kept) === count($value->atomicTypes)
            ? null
            : Type::namedObject($receiver->name, $key, TypeParser::union(...$kept));
    }

    /** Whether the call only looks at the item itself, as `fn ($name) => $name !== null` does. */
    private function isCheck(ReturnTypeProviderContext $context): bool
    {
        $invocation = $context->invocation;
        if ($invocation->arguments === []) {
            return true;
        }

        return (
            $invocation->name === 'filter'
            && count($invocation->arguments) === 1
            && preg_match(self::NOT_NULL, $invocation->arguments[0]->expression) === 1
        );
    }
}
