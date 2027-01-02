<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Analyzer\Types\TypeSubstitutor;
use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\CallReceiverHelper;
use CalebDW\MagoLaravel\Support\ParameterHelper;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Events\Dispatchable as EventDispatchable;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallArgument;
use Mago\Sdk\Syntax\CallExpression;
use Stringable;

use function array_filter;
use function array_map;
use function array_values;
use function implode;
use function in_array;
use function preg_match;
use function sprintf;
use function strtolower;

/**
 * Reports `SendInvoice::dispatch('a')` when the constructor of that job takes something else.
 */
final class ReportDispatchArguments implements MethodCallAnalysisHook
{
    private const JOB_METHODS = [
        'dispatch',
        'dispatchIf',
        'dispatchUnless',
        'dispatchSync',
        'dispatchAfterResponse',
    ];

    private const EVENT_METHODS = ['dispatch', 'dispatchIf', 'dispatchUnless', 'broadcast'];

    public function __construct(
        private readonly CallReceiverHelper $receivers,
    ) {}

    public function getTargets(): array
    {
        return [
            ...array_map(static fn(string $method): MethodTarget => MethodTarget::exact(
                Dispatchable::class,
                $method,
            ), self::JOB_METHODS),
            ...array_map(static fn(string $method): MethodTarget => MethodTarget::exact(
                EventDispatchable::class,
                $method,
            ), self::EVENT_METHODS),
        ];
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::ReceiverType,
            FileAnalysisRequirement::ArgumentTypes,
            FileAnalysisRequirement::SourceText,
            FileAnalysisRequirement::TargetSubtree,
        ];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        $class = $this->getClass($call, $context);
        if ($class === null) {
            return;
        }

        $span = ($call->member ?? $context->node)->span;
        $arguments = $this->getArguments($call, $context);
        $constructor = $context->codebase->getDeclaringMethod($class, '__construct');
        if ($constructor === null) {
            if ($arguments !== []) {
                $this->report($context, sprintf('`%s` has no constructor, so it takes no arguments.', $class), $span);
            }

            return;
        }

        $given = $this->checkArguments($context, $class, $constructor->parameters, $arguments);
        $missing = $given === null ? [] : ParameterHelper::getMissing($constructor->parameters, $given);
        if ($missing !== []) {
            $names = implode(', ', array_map(static fn(string $name): string => '`' . $name . '`', $missing));
            $this->report($context, sprintf('`%s` also needs %s.', $class, $names), $span);
        }
    }

    /** The class that is created, unless that could also be a child, or something else entirely. */
    private function getClass(CallExpression $call, NodeAnalysisContext $context): ?string
    {
        $receiver = $context->receiverType === null ? $this->receivers->get($call, $context)[0] ?? null : null;
        $class = $receiver === null ? null : $context->codebase->getClass($receiver->name);
        if (
            $receiver === null
            || !$this->isLaravels($receiver->name, (string) $call->getName($context->source), $context)
            || $class === null
            || $class->hasIncompleteHierarchy()
            || $class->flags->contains(MetadataFlags::ABSTRACT)
            || $receiver->isThis && $context->codebase->getClassDescendants($receiver->name) !== []
        ) {
            return null;
        }

        return $receiver->name;
    }

    private function isLaravels(string $class, string $method, NodeAnalysisContext $context): bool
    {
        $declaring = $context->codebase->getDeclaringMethod($class, $method)?->identifier->class ?? '';

        return in_array(
            strtolower($declaring),
            [strtolower(Dispatchable::class), strtolower(EventDispatchable::class)],
            strict: true,
        );
    }

    /** @return list<CallArgument> What goes to the constructor. */
    private function getArguments(CallExpression $call, NodeAnalysisContext $context): array
    {
        $method = strtolower((string) $call->getName($context->source));
        $condition = in_array($method, ['dispatchif', 'dispatchunless'], strict: true)
            ? $call->getArgument(0, 'boolean')
            : null;

        return array_values(array_filter(
            $call->arguments,
            static fn(CallArgument $argument): bool => $argument !== $condition,
        ));
    }

    /**
     * @param list<ParameterMetadata> $parameters
     * @param list<CallArgument> $arguments
     *
     * @return list<string>|null The parameters that are given, or null when that is not known.
     */
    private function checkArguments(
        NodeAnalysisContext $context,
        string $class,
        array $parameters,
        array $arguments,
    ): ?array {
        $given = [];
        foreach ($arguments as $position => $argument) {
            if ($argument->unpacked) {
                return null;
            }

            $parameter = ParameterHelper::find($parameters, $argument, $position);
            if ($parameter === null) {
                $this->report(
                    $context,
                    $argument->name === null
                        ? sprintf('`%s` has no parameter for this.', $class)
                        : sprintf('`%s` has no parameter `$%s`.', $class, $argument->name),
                    $argument->node->span,
                );

                return null;
            }

            $given[] = $parameter->name;
            $type = $context->argumentTypes[$argument->index] ?? null;
            $expected = $this->getExpected($parameter);
            if ($type === null || $expected === null || $this->isAccepted($context, $type, $expected)) {
                continue;
            }

            $this->report(
                $context,
                $this->describe($class, $parameter->name, $expected, $type),
                $argument->value->span,
            );
        }

        return $given;
    }

    private function getExpected(ParameterMetadata $parameter): ?Type
    {
        $type = $parameter->type?->type;

        return $type === null
            ? null
            : TypeSubstitutor::map($type, static fn(AtomicType $atomicType): ?Type => $atomicType
                instanceof GenericParameterType
                    ? $atomicType->constraint
                    : null);
    }

    /** Only what can never fit is refused, so `?User` is fine for a `User`. */
    private function isAccepted(NodeAnalysisContext $context, Type $type, Type $expected): bool
    {
        return (
            $context->types->canBeIdentical($type, $expected)
            || $context->types->isContainedBy($type, $expected)
            // Laravel's own file creates the object, and it is not in strict mode.
            || $context->types->canBeIdentical($expected, Type::string())
            && $context->types->isContainedBy($type, Type::namedObject(Stringable::class))
        );
    }

    /** @return non-empty-string */
    private function describe(string $class, string $parameter, Type $expected, Type $type): string
    {
        $wanted = (string) $expected;
        $given = (string) $type;

        // Two shapes are both called `array`, and that explains nothing.
        return $wanted === $given || preg_match('/^[\w\\\\|]+$/', $wanted . $given) !== 1
            ? sprintf('This is not what `%s` takes as `%s`.', $class, $parameter)
            : sprintf('`%s` takes `%s` as `%s`, not `%s`.', $class, $wanted, $parameter, $given);
    }

    /** @param non-empty-string $message */
    private function report(NodeAnalysisContext $context, string $message, Span $span): void
    {
        $context->report(Level::Error, Rule::DispatchArguments->value, Issue::new($message, $span));
    }
}
