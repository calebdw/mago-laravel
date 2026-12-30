<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Console\Command;
use Mago\Sdk\Analyzer\Type;
use ReflectionClass;
use Symfony\Component\Console\Application as ConsoleApplication;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

use function array_key_exists;
use function is_a;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;

/**
 * Reads the arguments and options an Artisan command defines.
 */
final class CommandHelper
{
    /** @var array<string, InputDefinition|null> */
    private array $definitions = [];

    public function __construct(
        private readonly Application $application,
    ) {}

    public function getArgumentType(string $command, string $name): ?Type
    {
        $definition = $this->getDefinition($command);

        return $definition !== null && $definition->hasArgument($name)
            ? $this->describeArgument($definition->getArgument($name))
            : null;
    }

    public function getOptionType(string $command, string $name): ?Type
    {
        $definition = $this->getDefinition($command);

        return match (true) {
            $definition === null => null,
            $definition->hasShortcut($name) => $this->describeOption($definition->getOptionForShortcut($name)),
            $definition->hasOption($name) => $this->describeOption($definition->getOption($name)),
            default => null,
        };
    }

    /** @param string $kind Either `argument` or `option`. */
    public function isMissing(string $command, string $kind, string $name): bool
    {
        $definition = $this->getDefinition($command);
        if ($definition === null) {
            return false;
        }

        // Every command gets these when it runs.
        foreach ([$definition, (new ConsoleApplication())->getDefinition()] as $inputs) {
            $exists = $kind === 'argument'
                ? $inputs->hasArgument($name)
                : $inputs->hasOption($name) || $inputs->hasShortcut($name) || $inputs->hasNegation($name);
            if ($exists) {
                return false;
            }
        }

        return $kind === 'argument' || $name !== 'env';
    }

    private function getDefinition(string $class): ?InputDefinition
    {
        return array_key_exists($class, $this->definitions)
            ? $this->definitions[$class]
            : ($this->definitions[$class] = $this->read($class));
    }

    private function read(string $class): ?InputDefinition
    {
        if (!is_a($class, Command::class, allow_string: true) || (new ReflectionClass($class))->isAbstract()) {
            return null;
        }

        try {
            return $this->application->boot()->make($class)->getDefinition();
        } catch (Throwable) {
            return null;
        }
    }

    private function describeArgument(InputArgument $argument): Type
    {
        if ($argument->isArray()) {
            return Type::list(Type::string());
        }

        return $argument->isRequired()
            ? Type::string()
            : TypeParser::union(Type::string(), $this->describeDefault($argument->getDefault()));
    }

    private function describeOption(InputOption $option): Type
    {
        if (!$option->acceptValue()) {
            return $option->isNegatable() ? TypeParser::nullable(Type::bool()) : Type::bool();
        }

        $isNullable = $option->isValueOptional() || !$option->isArray() && $option->getDefault() === null;
        $type = $isNullable ? TypeParser::nullable(Type::string()) : Type::string();

        return $option->isArray()
            ? Type::list($type)
            : TypeParser::union($type, $this->describeDefault($option->getDefault()));
    }

    private function describeDefault(mixed $default): Type
    {
        return match (true) {
            $default === null => Type::null(),
            is_bool($default) => Type::bool(),
            is_int($default) => Type::int(),
            is_float($default) => Type::float(),
            is_array($default) => Type::array(TypeParser::arrayKey(), Type::mixed()),
            default => Type::string(),
        };
    }
}
