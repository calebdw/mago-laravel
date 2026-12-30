<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Generator;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;

use function array_filter;
use function array_map;
use function array_shift;
use function array_values;
use function implode;
use function in_array;
use function is_array;
use function ksort;
use function method_exists;
use function sprintf;
use function str_starts_with;
use function strtolower;
use function var_export;

/**
 * Lists the builder methods a model forwards, read from the installed Laravel.
 *
 * A model hands its calls to a new builder, so what the builder calls `$this`
 * is not the model. Mago's mixins take it to be, hence this list of the same
 * methods with the builder spelled out.
 */
final class ModelQueriesGenerator
{
    private const BUILDER = '\\' . EloquentBuilder::class . '<TModel>';

    public function __construct(
        private readonly PatchIndex $patches,
        private readonly DocBlockReader $docs = new DocBlockReader(),
    ) {}

    public function generate(): string
    {
        $methods = [
            ...$this->describeAll(QueryBuilder::class, '\\' . QueryBuilder::class),
            ...$this->describeAll(EloquentBuilder::class, self::BUILDER),
        ];
        ksort($methods);

        return (
            "<?php\n\nnamespace CalebDW\\MagoLaravel\\Stubs;\n\n"
            . "/** @template TModel of \\Illuminate\\Database\\Eloquent\\Model */\nabstract class ModelQueries\n{\n"
            . implode("\n", $methods)
            . "}\n"
        );
    }

    /**
     * @param class-string $class
     *
     * @return array<string, string>
     */
    private function describeAll(string $class, string $receiver): array
    {
        $methods = [];
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $name = $method->getName();
            if (!$method->isStatic() && !str_starts_with($name, '__') && !$this->isDeclaredByModel($name)) {
                $methods[$name] = $this->describe($method, $class, $receiver);
            }
        }

        return $methods;
    }

    private function isDeclaredByModel(string $method): bool
    {
        return method_exists(Model::class, $method) && (new ReflectionMethod(Model::class, $method))->isPublic();
    }

    /** @param class-string $class */
    private function describe(ReflectionMethod $method, string $class, string $receiver): string
    {
        $types = new DocTypes($this->getDocBlocks($method, $class, $receiver));

        $tags = [];
        $signature = [];
        foreach ($method->getParameters() as $parameter) {
            $variable = ($parameter->isVariadic() ? '...' : '') . '$' . $parameter->getName();
            $type =
                $types->parameters['$' . $parameter->getName()]
                ?? $this->getNativeType($parameter->getType(), $receiver)
                ?? 'mixed';
            $tags[] = "@param {$type} {$variable}";
            $signature[] = ($parameter->isPassedByReference() ? '&' : '') . $variable . $this->getDefault($parameter);
        }

        // The Eloquent builder returns itself for whatever it does not pass through.
        $tags[] =
            '@return '
            . (
                $class === QueryBuilder::class && !$this->isPassedThrough($method->getName())
                    ? self::BUILDER
                    : $types->return ?? $this->getNativeType($method->getReturnType(), $receiver) ?? 'mixed'
            );

        return sprintf(
            "/**\n * %s\n */\npublic function %s(%s) {}\n",
            implode("\n * ", [...array_values($types->templates), ...$tags]),
            $method->getName(),
            implode(', ', $signature),
        );
    }

    private function isPassedThrough(string $method): bool
    {
        /** @var mixed $passthru */
        $passthru = (new ReflectionClass(EloquentBuilder::class))->getDefaultProperties()['passthru'] ?? [];

        return (
            is_array($passthru) && in_array(strtolower($method), array_map(strtolower(...), $passthru), strict: true)
        );
    }

    /**
     * @param class-string $class
     *
     * @return list<PhpDocNode> The patches first, as they are more precise than Laravel itself.
     */
    private function getDocBlocks(ReflectionMethod $method, string $class, string $receiver): array
    {
        $declaring = $this->getDeclaringClass($method);

        return array_values(array_filter(array_map(
            fn(array $source): ?PhpDocNode => $source[0] === null
                ? null
                : $this->docs->read($source[0], $source[1], $method->getName(), $receiver),
            [
                [$this->patches->getFile($class), $class],
                [$this->patches->getFile($declaring->getName()), $declaring->getName()],
                [(string) $declaring->getFileName(), $declaring->getName()],
            ],
        )));
    }

    /**
     * Reflection names the class that uses a trait, not the trait itself.
     *
     * @return ReflectionClass<object>
     */
    private function getDeclaringClass(ReflectionMethod $method): ReflectionClass
    {
        $pending = $method->getDeclaringClass()->getTraits();
        while ($pending !== []) {
            $trait = array_shift($pending);
            if ($trait->getFileName() === $method->getFileName()) {
                return $trait;
            }

            $pending = [...$pending, ...$trait->getTraits()];
        }

        return $method->getDeclaringClass();
    }

    private function getNativeType(?ReflectionType $type, string $receiver): ?string
    {
        if ($type instanceof ReflectionUnionType) {
            return implode('|', array_map(
                fn(ReflectionType $member): string => $this->getNativeType($member, $receiver) ?? 'mixed',
                $type->getTypes(),
            ));
        }

        if (!$type instanceof ReflectionNamedType) {
            return $type === null ? null : 'mixed';
        }

        $name = $type->getName();
        $nullable = $type->allowsNull() && $name !== 'mixed' && $name !== 'null' ? 'null|' : '';

        return $nullable . match (true) {
            $name === 'static', $name === 'self' => $receiver,
            $type->isBuiltin() => $name,
            default => '\\' . $name,
        };
    }

    private function getDefault(ReflectionParameter $parameter): string
    {
        return $parameter->isDefaultValueAvailable()
            ? ' = ' . var_export($parameter->getDefaultValue(), return: true)
            : '';
    }
}
