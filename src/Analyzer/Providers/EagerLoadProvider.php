<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ClosureKeyReader;
use CalebDW\MagoLaravel\Support\ClosureSignatureHelper;
use CalebDW\MagoLaravel\Support\LoadedModelHelper;
use CalebDW\MagoLaravel\Support\RelationNameHelper;
use CalebDW\MagoLaravel\Support\RelationQueryHelper;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\QueriesRelationships;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\CallableSignatureOverride;
use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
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
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_keys;
use function array_map;
use function is_array;
use function preg_match;
use function substr;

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

    private const NAME = '/^([\'"])[\w.:, ]+\1$/';

    public function __construct(
        private readonly LoadedModelHelper $models,
        private readonly RelationQueryHelper $queries,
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
        $expression = $invocation->getArgument(0, 'relations', 'relation')->expression ?? '';
        $closures = $this->closures->read($expression);
        $name = preg_match(self::NAME, $expression) === 1 ? substr($expression, offset: 1, length: -1) : null;
        $callback = $name !== null && ClosureSignatureHelper::isClosure($invocation, 1, 'callback')
            ? $invocation->getArgument(1, '$callback', 'callback')->expression ?? null
            : null;
        $receiver = $invocation->receiverType->atomicTypes[0] ?? null;
        if ($closures === [] && $callback === null || !$receiver instanceof NamedObjectType) {
            return null;
        }

        $model = $this->models->get($receiver, $codebase);
        $method = $codebase->getDeclaringMethod((string) $invocation->declaringClass, $invocation->name);
        if ($model === null || $method === null) {
            return null;
        }

        // Eager loading passes the relation itself, and counting a query for the related model.
        $isLoaded = preg_match('/^(?:with|load)(?:only|missing)?$/', $invocation->name) === 1;
        $getQuery = fn(string $path, string $closure): ?Type => $isLoaded
            ? $this->queries->getRelation($model, $path, RelationQueryHelper::readHint($closure), $codebase)
            : $this->queries->getBuilder($model, $path, RelationQueryHelper::readHint($closure), $codebase);
        $relations = $closures === [] ? null : $this->describe($closures, $getQuery);
        $callback =
            $name === null || $callback === null
                ? null
                : self::getClosure($getQuery(RelationNameHelper::clean($name), $callback));

        return new EffectiveCallableSignature(
            array_map(
                static fn(ParameterMetadata $parameter): CallableParameter => new CallableParameter(
                    $parameter->name,
                    match ($parameter->name) {
                        '$relations', '$relation' => $relations,
                        '$callback' => $callback,
                        default => null,
                    } ?? $parameter->type?->type,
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

    /**
     * @param array<array-key, mixed> $closures
     * @param Closure(string, string): ?Type $getQuery
     */
    private function describe(array $closures, Closure $getQuery, string $prefix = ''): Type
    {
        $items = [];
        foreach (array_keys($closures) as $name) {
            $path = $prefix . RelationNameHelper::clean((string) $name);
            $items[] = new ArrayItem(
                new ArrayKey(ArrayKeyKind::String, $name),
                optional: true,
                type: is_array($closures[$name])
                    ? $this->describe($closures[$name], $getQuery, $path . '.')
                    : self::getClosure($getQuery($path, (string) $closures[$name])),
            );
        }

        return Type::fromAtomic(
            new KeyedArrayType($items, keyType: TypeParser::arrayKey(), valueType: Type::mixed(), nonEmpty: false),
        );
    }

    private static function getClosure(?Type $query): Type
    {
        return $query === null ? Type::mixed() : RelationQueryHelper::createClosure($query);
    }
}
