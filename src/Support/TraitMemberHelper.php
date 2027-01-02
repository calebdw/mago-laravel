<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Composer\Autoload\ClassLoader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Symfony\Component\Finder\Finder;

use function array_chunk;
use function array_diff;
use function array_keys;
use function is_a;
use function is_subclass_of;
use function realpath;
use function str_starts_with;
use function strtolower;
use function strtr;
use function substr;

/**
 * Knows what the classes that use a trait have, as Mago checks a trait on its own.
 */
final class TraitMemberHelper
{
    private const int BATCH = 500;

    /** @var array<string, list<string>>|null */
    private ?array $users = null;

    public function __construct(
        private readonly BuilderCallHelper $calls,
        private readonly MacroHelper $macros,
        private readonly ModelPropertyResolver $properties,
    ) {}

    public function hasMethod(string $trait, string $method, Codebase $codebase): bool
    {
        $method = strtolower($method);

        return $this->isTrueForUsers(
            $trait,
            $codebase,
            fn(string $class): bool => (
                $codebase->methodExists($class, $method)
                || $this->macros->find($class, $method) !== null
                || $this->calls->find($this->createType($class), $method, $codebase) !== null
                || (is_subclass_of($class, Builder::class) || is_subclass_of($class, Relation::class))
                && $codebase->methodExists(QueryBuilder::class, $method)
            ),
        );
    }

    public function hasProperty(string $trait, string $property, Codebase $codebase): bool
    {
        return $this->isTrueForUsers(
            $trait,
            $codebase,
            fn(string $class): bool => (
                $codebase->propertyExists($class, '$' . $property)
                || $codebase->magicPropertyExists($class, '$' . $property)
                || is_subclass_of($class, Model::class)
                && $this->properties->getUndocumented($class, $property, $codebase) !== null
            ),
        );
    }

    public function hasConstant(string $trait, string $constant, Codebase $codebase): bool
    {
        return $this->isTrueForUsers(
            $trait,
            $codebase,
            static fn(string $class): bool => (
                $codebase->classConstantExists($class, $constant) || $codebase->enumCaseExists($class, $constant)
            ),
        );
    }

    /** @param class-string $parent */
    public function extends(string $trait, string $parent, Codebase $codebase): bool
    {
        return $this->isTrueForUsers($trait, $codebase, static fn(string $class): bool => is_a(
            $class,
            $parent,
            allow_string: true,
        ));
    }

    /** @param \Closure(string): bool $check */
    private function isTrueForUsers(string $trait, Codebase $codebase, \Closure $check): bool
    {
        $this->users ??= $this->findUsers($codebase);
        $users = $this->users[strtolower($trait)] ?? [];
        foreach ($users as $user) {
            if (!$check($user)) {
                return false;
            }
        }

        return $users !== [];
    }

    /**
     * Mago does not count them as descendants of the trait.
     *
     * @return array<string, list<string>>
     */
    private function findUsers(Codebase $codebase): array
    {
        $names = $this->getOwnNames();
        $classes = [];
        foreach (array_chunk($names, self::BATCH) as $batch) {
            foreach ($codebase->getMultipleClassLikes($batch) as $class) {
                if ($class === null || $class->kind === ClassLikeKind::Trait) {
                    continue;
                }

                $classes[strtolower($class->name)] = $class;
            }
        }

        $users = [];
        foreach ($classes as $class) {
            // A class lists the traits of its parent as well.
            $inherited = $classes[strtolower($class->directParentClass ?? '')]->usedTraits ?? [];
            foreach (array_diff($class->usedTraits, $inherited) as $trait) {
                $users[$trait][] = $class->originalName;
            }
        }

        return $users;
    }

    /** @return list<string> The classes outside of `vendor` that use a trait. */
    private function getOwnNames(): array
    {
        $names = [];
        foreach (ClassLoader::getRegisteredLoaders() as $vendor => $loader) {
            foreach ($loader->getPrefixesPsr4() as $namespace => $directories) {
                foreach ($directories as $directory) {
                    // A package of the project itself is only a link in `vendor`.
                    $path = realpath($directory);
                    if ($path === false || str_starts_with($path, $vendor . '/')) {
                        continue;
                    }

                    foreach ((new Finder())
                        ->files()
                        ->name('/^[A-Z]\w*\.php$/')
                        ->contains('/^[ \t]+use\s+[\w\\\\]/m')
                        ->in($path) as $file) {
                        $name = substr($file->getRelativePathname(), offset: 0, length: -4);
                        $names[$namespace . strtr($name, from: '/', to: '\\')] = true;
                    }
                }
            }
        }

        return array_keys($names);
    }

    private function createType(string $class): NamedObjectType
    {
        return new NamedObjectType(
            $class,
            null,
            null,
            static: false,
            isThis: false,
            intersections: null,
            remappedParameters: false,
        );
    }
}
