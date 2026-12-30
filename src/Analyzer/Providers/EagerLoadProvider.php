<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ClosureKeyReader;
use CalebDW\MagoLaravel\Support\LoadedModelHelper;
use CalebDW\MagoLaravel\Support\ModelBuilderHelper;
use CalebDW\MagoLaravel\Support\ModelRelationHelper;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\QueriesRelationships;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\CallableSignatureOverride;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\ArrayKey;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\CallableSignature;
use Mago\Sdk\Analyzer\Type\CallableType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_keys;
use function array_map;
use function explode;
use function in_array;
use function is_array;
use function preg_match;
use function preg_replace;

/**
 * Types the closures in `with(['posts' => fn ($query) => ...])`, `load()` and `withCount()`.
 */
final class EagerLoadProvider implements CallableSignatureOverride, CallableSignatureProvider, MethodReturnTypeProvider
{
    /** @var non-empty-array<class-string, non-empty-list<string>> */
    private const TARGETS = [
        ModelCallProvider::QUERIES => ['with', 'withOnly', ...self::COUNTS],
        Builder::class => ['with', 'withOnly', ...self::COUNTS],
        QueriesRelationships::class => self::COUNTS,
        Model::class => ['with', 'load', 'loadMissing', ...self::LOADED_COUNTS],
        Collection::class => ['load', 'loadMissing', ...self::LOADED_COUNTS],
    ];

    private const COUNTS = ['withAggregate', 'withCount', 'withMax', 'withMin', 'withSum', 'withAvg', 'withExists'];

    private const LOADED_COUNTS = [
        'loadAggregate',
        'loadCount',
        'loadMax',
        'loadMin',
        'loadSum',
        'loadAvg',
        'loadExists',
    ];

    public function __construct(
        private readonly LoadedModelHelper $models,
        private readonly ModelBuilderHelper $builders,
        private readonly ModelRelationHelper $relations,
        private readonly ClosureKeyReader $closures,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach (self::TARGETS as $class => $methods) {
            foreach ($methods as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $invocation = $context->invocation;
        $codebase = $context->codebase;
        $closures = $this->closures->read($invocation->getArgument(0, 'relations', 'relation')->expression ?? '');
        $receiver = $invocation->receiverType->atomicTypes[0] ?? null;
        if ($closures === [] || !$receiver instanceof NamedObjectType) {
            return null;
        }

        $model = $this->models->get($receiver, $codebase);
        $method = $codebase->getDeclaringMethod((string) $invocation->declaringClass, $invocation->name);
        if ($model === null || $method === null) {
            return null;
        }

        // Eager loading passes the relation itself, and counting a query for the related model.
        $isLoaded = preg_match('/^(?:with|load)(?:only|missing)?$/', $invocation->name) === 1;
        $relations = $this->describe($closures, fn(string $path): ?Type => $isLoaded
            ? $this->relations->getRelation($model, $path, $codebase)
            : $this->getQuery($model, $path, $codebase));

        return new EffectiveCallableSignature(
            array_map(
                static fn(ParameterMetadata $parameter): CallableParameter => new CallableParameter(
                    $parameter->name,
                    in_array($parameter->name, ['$relations', '$relation'], strict: true)
                        ? $relations
                        : $parameter->type?->type,
                    hasDefault: $parameter->flags->contains(MetadataFlags::HAS_DEFAULT),
                ),
                $method->parameters,
            ),
            displayName: $method->originalName,
        );
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return null;
    }

    private function getQuery(NamedObjectType $model, string $path, Codebase $codebase): ?Type
    {
        $related = $this->relations->getRelated($model, $path, $codebase);

        return $related === null ? null : $this->builders->getBuilderType($related, $codebase);
    }

    /**
     * @param array<array-key, mixed> $closures
     * @param Closure(string): ?Type $getQuery
     */
    private function describe(array $closures, Closure $getQuery, string $prefix = ''): Type
    {
        $items = [];
        foreach (array_keys($closures) as $name) {
            $path = $prefix . $this->getRelationName((string) $name);
            $items[] = new ArrayItem(
                new ArrayKey(ArrayKeyKind::String, $name),
                optional: true,
                type: is_array($closures[$name])
                    ? $this->describe($closures[$name], $getQuery, $path . '.')
                    : $this->getClosure($getQuery($path)),
            );
        }

        return Type::fromAtomic(
            new KeyedArrayType($items, keyType: TypeParser::arrayKey(), valueType: Type::mixed(), nonEmpty: false),
        );
    }

    /** Drops the columns of `posts:id`, and the name in `posts as total`. */
    private function getRelationName(string $name): string
    {
        return (string) preg_replace('/\s+as\s.*$/i', replacement: '', subject: explode(':', $name, limit: 2)[0]);
    }

    private function getClosure(?Type $query): Type
    {
        if ($query === null) {
            return Type::mixed();
        }

        $signature = new CallableSignature(
            pure: false,
            closure: true,
            parameters: [new CallableParameter('$query', $query)],
            returnType: Type::mixed(),
            source: null,
            constraints: [],
        );

        return Type::fromAtomic(new CallableType($signature, alias: null));
    }
}
