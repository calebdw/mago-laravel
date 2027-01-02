<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\ClassLikeStringType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Throwable;

use function array_key_exists;
use function class_exists;
use function interface_exists;
use function is_object;

/**
 * Knows what the booted application has in its container, such as the class behind `auth`.
 */
final class ContainerHelper
{
    /** @var array<string, string|null> */
    private array $classes = [];

    public function __construct(
        private readonly Application $application,
    ) {}

    /** What `make()` gives for these names and classes, or null when one of them is not known. */
    public function getMade(?Type $abstract): ?Type
    {
        $types = [];
        foreach ($abstract->atomicTypes ?? [] as $atomicType) {
            $type = $this->getInstance($atomicType);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return ArrayHelper::unique($types);
    }

    public function getBound(string $name): ?Type
    {
        if (!array_key_exists($name, $this->classes)) {
            $this->classes[$name] = $this->resolve($name);
        }

        return $this->classes[$name] === null ? null : TypeParser::plainObject($this->classes[$name]);
    }

    private function getInstance(AtomicType $abstract): ?Type
    {
        $literal = Type::fromAtomic($abstract)->getLiteralString();
        if ($literal !== null) {
            return class_exists($literal) || interface_exists($literal)
                ? TypeParser::plainObject($literal)
                : $this->getBound($literal);
        }

        $class = $abstract instanceof ScalarType ? $abstract->refinement : null;

        $constraint = $class instanceof ClassLikeStringType ? $class->constraint : null;

        return $constraint === null ? null : Type::fromAtomic($constraint);
    }

    private function resolve(string $name): ?string
    {
        try {
            $application = $this->application->boot();
            /** @var mixed $instance */
            $instance = $application->bound($name) ? $application->make($name) : null;
        } catch (Throwable) {
            return null;
        }

        return is_object($instance) ? $instance::class : null;
    }
}
