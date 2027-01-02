<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\MethodHelper;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ConditionalType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\Visibility;

use function is_a;

/**
 * Tells a response from a promise: `Http::get()` gives the one, `Http::async()->get()` the other.
 */
final class HttpClientProvider implements MethodReturnTypeProvider
{
    private const array REQUESTS = ['async', 'delete', 'get', 'head', 'patch', 'post', 'put', 'send'];

    public function __construct(
        private readonly MethodHelper $methods,
    ) {}

    public function getTargets(): array
    {
        $targets = [MethodTarget::allMethods(Http::class), MethodTarget::allMethods(Factory::class)];
        foreach (self::REQUESTS as $method) {
            $targets[] = MethodTarget::exact(PendingRequest::class, $method);
        }

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $receiver = $invocation->receiverType->atomicTypes[0] ?? null;
        $isRequest =
            $receiver instanceof NamedObjectType && is_a($receiver->name, PendingRequest::class, allow_string: true);
        if ($invocation->name === 'async') {
            $isAsync = $invocation->getArgument(0, '$async', 'async')->type ?? Type::true();

            return Type::namedObject(PendingRequest::class, $isAsync);
        }

        $isKnown = $isRequest
            ? ($receiver->parameters ?? []) !== []
            : $context->codebase->getDeclaringMethod(Factory::class, $invocation->name) !== null;
        $method = $isKnown ? null : $context->codebase->getDeclaringMethod(PendingRequest::class, $invocation->name);
        $request = Type::namedObject(PendingRequest::class, Type::false())->atomicTypes[0];
        if ($method === null || $method->visibility !== Visibility::Public || !$request instanceof NamedObjectType) {
            return null;
        }

        return $this->select($this->methods->describe($method, $request, $context->codebase)->returnType, $context);
    }

    private function select(Type $type, ReturnTypeProviderContext $context): Type
    {
        $types = [];
        foreach ($type->atomicTypes as $atomicType) {
            if (!$atomicType instanceof ConditionalType) {
                $types[] = Type::fromAtomic($atomicType);

                continue;
            }

            $isMet = $context->types->isContainedBy($atomicType->subject, $atomicType->target);
            $types[] = $isMet !== $atomicType->negated ? $atomicType->then : $atomicType->otherwise;
        }

        return TypeParser::union(...$types);
    }
}
