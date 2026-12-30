<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\BuilderCall;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\DeclaredReturnType;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use ReflectionMethod;

use function array_key_exists;
use function class_exists;
use function is_a;
use function method_exists;

/**
 * Types the calls a model does declare: protected methods with the `Scope`
 * attribute, and queries that use the model's own builder or collection.
 */
final class ModelCallProvider implements CallableSignatureProvider, MethodReturnTypeProvider
{
    /** The class, generated during the analysis, with the queries a model forwards. */
    public const QUERIES = 'CalebDW\MagoLaravel\Stubs\ModelQueries';

    /** @var array<string, bool> */
    private array $overridden = [];

    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly ModelBuilderHelper $builderHelper,
        private readonly DeclaredReturnType $declaredReturnType,
        private readonly bool $forwardModelCalls,
    ) {}

    public function getTargets(): array
    {
        return [MethodTarget::allMethods(Model::class), MethodTarget::allMethods(self::QUERIES)];
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        return $this->findScope($context->invocation, $context->codebase)?->signature;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $types = [];
        foreach ($context->invocation->receiverType->atomicTypes ?? [] as $model) {
            $type = $model instanceof NamedObjectType && is_a($model->name, Model::class, allow_string: true)
                ? $this->resolve($model, $context)
                : null;
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return $types === [] ? null : TypeParser::union(...$types);
    }

    private function resolve(NamedObjectType $model, ReturnTypeProviderContext $context): ?Type
    {
        $name = $context->invocation->name;
        if ($this->isOverridden($model->name, $name)) {
            return $this->findScope($context->invocation, $context->codebase)?->returnType;
        }

        if (!$this->builderHelper->isCustomized($model->name)) {
            return null;
        }

        $method = $context->codebase->getMethod(Model::class, $name) ?? $context->codebase->getMethod(
            self::QUERIES,
            $name,
        );

        return (
            $method === null
                ? null
                : $this->declaredReturnType->resolve($method, ['TModel' => Type::fromAtomic($model)], $context)
        );
    }

    private function findScope(Invocation $invocation, Codebase $codebase): ?BuilderCall
    {
        $model = $invocation->receiverType->atomicTypes[0] ?? null;
        if (
            !$this->forwardModelCalls
            || !$model instanceof NamedObjectType
            || !$this->isOverridden($model->name, $invocation->name)
        ) {
            return null;
        }

        return $this->calls->findScope(
            $model,
            $invocation->name,
            $this->builderHelper->getBuilderType($model, $codebase),
            $codebase,
        );
    }

    /** Whether the application declares the method, rather than Laravel. */
    private function isOverridden(string $model, string $method): bool
    {
        $key = $model . '::' . $method;

        return array_key_exists($key, $this->overridden)
            ? $this->overridden[$key]
            : ($this->overridden[$key] =
                class_exists($model)
                && method_exists($model, $method)
                && (new ReflectionMethod($model, $method))->getDeclaringClass()->getName() !== Model::class);
    }
}
