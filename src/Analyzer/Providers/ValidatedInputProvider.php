<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\ColumnHelper;
use CalebDW\MagoLaravel\Support\LiteralHelper;
use CalebDW\MagoLaravel\Support\ValidationHelper;
use Illuminate\Support\Traits\InteractsWithData;
use Illuminate\Support\ValidatedInput;
use Mago\Sdk\Analyzer\Argument;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_map;
use function strpbrk;

/**
 * Types `$request->safe()->only()`, `except()` and `input()`.
 */
final class ValidatedInputProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly ValidationHelper $validation,
        private readonly ColumnHelper $columns,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(InteractsWithData::class, 'only'),
            MethodTarget::exact(InteractsWithData::class, 'except'),
            MethodTarget::exact(ValidatedInput::class, 'input'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $input = $invocation->receiverType->atomicTypes[0] ?? null;
        $data =
            $input instanceof NamedObjectType && $input->name === ValidatedInput::class
                ? $input->parameters[0] ?? null
                : null;
        if ($data === null) {
            return null;
        }

        if ($invocation->name === 'input') {
            $key = $invocation->getArgument(0, '$key', 'key')?->type?->getLiteralString();

            return $key === null
                ? null
                : $this->columns->getType(
                    $data,
                    $key,
                    $context->codebase,
                    $invocation->getArgument(1, '$default', 'default')?->type,
                );
        }

        $keys = $this->getKeys($invocation);

        return match (true) {
            $keys === null => null,
            $invocation->name === 'only' => $this->validation->pick($data, $keys),
            default => $this->validation->omit($data, $keys),
        };
    }

    /**
     * Both take an array or a key per argument.
     *
     * @return list<string>|null
     */
    private function getKeys(Invocation $invocation): ?array
    {
        $first = $invocation->arguments[0]->type ?? null;
        $isArray =
            ($first->atomicTypes[0] ?? null) instanceof ListType
            || ($first->atomicTypes[0] ?? null) instanceof KeyedArrayType;
        $keys = $isArray
            ? LiteralHelper::getList($first)
            : array_map(
                static fn(Argument $argument): ?string => $argument->type?->getLiteralString(),
                $invocation->arguments,
            );

        $known = [];
        foreach ($keys ?? [null] as $key) {
            // A path reaches into the array, which changes more than one key.
            if ($key === null || strpbrk($key, characters: '.*') !== false) {
                return null;
            }

            $known[] = $key;
        }

        return $known;
    }
}
