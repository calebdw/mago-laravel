<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use CalebDW\MagoLaravel\Support\ModelRelationHelper;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\QueriesRelationships;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\CallableSignatureOverride;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\CallableSignature;
use Mago\Sdk\Analyzer\Type\CallableType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_map;
use function preg_match;

/**
 * Gives the closure of `whereHas()` and the like a query for the related model.
 */
final class RelationClosureProvider implements
    CallableSignatureOverride,
    CallableSignatureProvider,
    MethodReturnTypeProvider
{
    private const METHODS = [
        'has',
        'whereHas',
        'orWhereHas',
        'withWhereHas',
        'doesntHave',
        'whereDoesntHave',
        'orWhereDoesntHave',
        'whereRelation',
        'orWhereRelation',
        'whereDoesntHaveRelation',
        'orWhereDoesntHaveRelation',
    ];

    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly ModelBuilderHelper $builderHelper,
        private readonly ModelRelationHelper $relations,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([ModelCallProvider::QUERIES, Builder::class, QueriesRelationships::class] as $class) {
            foreach (self::METHODS as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $invocation = $context->invocation;
        $receiver = $invocation->receiverType->atomicTypes[0] ?? null;
        $relation = $this->getRelation($invocation);
        $model = $receiver instanceof NamedObjectType ? $this->calls->getModel($receiver, $context->codebase) : null;
        $method = $context->codebase->getMethod(Builder::class, $invocation->name);
        if ($model === null || $method === null) {
            return null;
        }

        $related = $relation === null ? null : $this->relations->getRelated($model, $relation, $context->codebase);
        if ($relation !== null && $related === null) {
            return null;
        }

        // Laravel says that it is a query for the same model, which a relation rarely is.
        $query = $related === null
            ? Type::namedObject(Builder::class, TypeParser::plainObject(Model::class))
            : $this->builderHelper->getBuilderType($related, $context->codebase);

        $closure = Type::fromAtomic(
            new CallableType(
                new CallableSignature(
                    pure: false,
                    closure: true,
                    parameters: [new CallableParameter('$query', $query)],
                    returnType: Type::mixed(),
                    source: null,
                    constraints: [],
                ),
                alias: null,
            ),
        );

        return new EffectiveCallableSignature(
            array_map(
                fn(ParameterMetadata $parameter): CallableParameter => new CallableParameter(
                    $parameter->name,
                    $this->getParameterType($parameter, $closure),
                    hasDefault: $parameter->flags->contains(MetadataFlags::HAS_DEFAULT),
                ),
                $method->parameters,
            ),
            displayName: 'Builder::' . $method->originalName,
        );
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return null;
    }

    /** Mago asks for the signature before it types the arguments, so only their source is known. */
    private function getRelation(Invocation $invocation): ?string
    {
        $matches = [];
        $expression = $invocation->getArgument(0, '$relation', 'relation')->expression ?? '';

        return preg_match('/^([\'"])([\w.]+)\1$/', $expression, $matches) === 1 ? $matches[2] : null;
    }

    private function getParameterType(ParameterMetadata $parameter, Type $closure): ?Type
    {
        return match (true) {
            $parameter->name === '$relation' => Type::string(),
            $parameter->name === '$callback' => Type::union($closure, Type::null()),
            $parameter->name === '$column' => Type::union(
                $closure,
                Type::string(),
                Type::array(TypeParser::arrayKey(), Type::mixed()),
                Type::namedObject(Expression::class),
            ),
            default => $parameter->type?->type,
        };
    }
}
