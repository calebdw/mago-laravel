<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;

/**
 * Types `$user = throw_unless(User::find(1), 'Nobody')`, which never gives `null` or `false`.
 */
final class ThrowUnlessProvider implements FunctionReturnTypeProvider
{
    public function getTargets(): array
    {
        return [FunctionTarget::exact('throw_unless')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $condition = $context->invocation->getArgument(0, '$condition', 'condition')?->type;
        $types = [];
        foreach ($condition->atomicTypes ?? [] as $type) {
            $isNull = $type instanceof SimpleAtomicType && $type->kind === SimpleAtomicTypeKind::Null;
            if ($isNull || $type instanceof ScalarType && $type->refinement === false) {
                continue;
            }

            $types[] = Type::fromAtomic($type);
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }
}
