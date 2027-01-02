<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ColumnHelper;
use CalebDW\MagoLaravel\Support\LiteralHelper;
use CalebDW\MagoLaravel\Support\ValidationHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\ValidatedInput;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use ReflectionClass;

use function count;
use function is_a;

/**
 * Types `$request->validated()` and `$request->safe()` from the rules of the request.
 */
final class FormRequestProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ValidationHelper $validation,
        private readonly ColumnHelper $columns,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::exact(FormRequest::class, 'validated'), MethodTarget::exact(FormRequest::class, 'safe')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $shape = $this->getShape($invocation->receiverType, $invocation->name);
        if ($shape === null) {
            return null;
        }

        if ($invocation->name === 'safe') {
            $keys = $invocation->getArgument(0, '$keys', 'keys')?->type;
            if ($keys === null || $this->isNull($keys)) {
                return Type::namedObject(ValidatedInput::class, $shape);
            }

            $keys = LiteralHelper::getList($keys);

            return $keys === null ? null : $this->validation->pick($shape, $keys);
        }

        $argument = $invocation->getArgument(0, '$key', 'key');
        if ($argument === null || $argument->type !== null && $this->isNull($argument->type)) {
            return $shape;
        }

        $key = $argument->type?->getLiteralString();

        return $key === null
            ? null
            : $this->columns->getType(
                $shape,
                $key,
                $context->codebase,
                $invocation->getArgument(1, '$default', 'default')?->type,
            );
    }

    private function getShape(?Type $requests, string $method): ?Type
    {
        $request = $requests->atomicTypes[0] ?? null;
        if (count($requests->atomicTypes ?? []) !== 1 || !$request instanceof NamedObjectType) {
            return null;
        }

        // A request that has its own version of the method can return anything.
        return is_a($request->name, FormRequest::class, allow_string: true)
        && (new ReflectionClass($request->name))->getMethod($method)->class === FormRequest::class
            ? $this->validation->getShape($request->name)
            : null;
    }

    private function isNull(Type $type): bool
    {
        $atomicType = $type->atomicTypes[0];

        return (
            count($type->atomicTypes) === 1
            && $atomicType instanceof SimpleAtomicType
            && $atomicType->kind === SimpleAtomicTypeKind::Null
        );
    }
}
