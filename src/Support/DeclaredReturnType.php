<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeSubstitutor;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\ConditionalType;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\VariableType;

use function in_array;
use function substr;

/**
 * Works out what a declared method returns for the models at hand, as a
 * provider is not told the type Mago resolved.
 */
final class DeclaredReturnType
{
    public function __construct(
        private readonly ModelBuilderHelper $builderHelper,
    ) {}

    /**
     * @param array<string, Type> $templates
     *
     * @return Type|null Null when Mago's own result is as good.
     */
    public function resolve(FunctionLikeMetadata $method, array $templates, ReturnTypeProviderContext $context): ?Type
    {
        $declared = $method->returnType?->type;
        if ($declared === null) {
            return null;
        }

        $selected = $this->selectBranch($declared, $method, $context);
        if ($selected === null || !$this->mentionsCustomizable($selected)) {
            return null;
        }

        $resolved = $this->builderHelper->specialize($selected, $templates, $context->codebase);

        return $this->contains($resolved, static fn(AtomicType $type): bool => $type instanceof GenericParameterType)
            ? null
            : $resolved;
    }

    /** @return Type|null Null when a conditional type could be either. */
    public function selectBranch(Type $type, FunctionLikeMetadata $method, ReturnTypeProviderContext $context): ?Type
    {
        $conditional = $type->atomicTypes[0];
        if (!$conditional instanceof ConditionalType) {
            return $type;
        }

        $subject = $conditional->subject->atomicTypes[0];
        if (!$subject instanceof VariableType) {
            return null;
        }

        $argument = $this->getArgumentType($subject->name, $method->parameters, $context);
        if ($argument === null) {
            return null;
        }

        return match (true) {
            $context->types->isContainedBy($argument, $conditional->target) => $conditional->negated
                ? $conditional->otherwise
                : $conditional->then,
            $context->types->canBeIdentical($argument, $conditional->target) => null,
            default => $conditional->negated ? $conditional->then : $conditional->otherwise,
        };
    }

    /** @param list<ParameterMetadata> $parameters */
    private function getArgumentType(string $name, array $parameters, ReturnTypeProviderContext $context): ?Type
    {
        foreach ($parameters as $index => $parameter) {
            if ($parameter->name !== $name) {
                continue;
            }

            $argument = $context->invocation->getArgument($index, $name, substr($name, offset: 1));

            return $argument === null ? $parameter->defaultType?->type : $argument->type;
        }

        return null;
    }

    private function mentionsCustomizable(Type $type): bool
    {
        return $this->contains(
            $type,
            static fn(AtomicType $member): bool => (
                $member instanceof NamedObjectType
                && in_array($member->name, [Builder::class, Collection::class], strict: true)
            ),
        );
    }

    /** @param Closure(AtomicType): bool $matches */
    private function contains(Type $type, Closure $matches): bool
    {
        $found = false;
        TypeSubstitutor::map($type, static function (AtomicType $member) use ($matches, &$found): ?Type {
            $found = $found || $matches($member);

            return null;
        });

        return $found;
    }
}
