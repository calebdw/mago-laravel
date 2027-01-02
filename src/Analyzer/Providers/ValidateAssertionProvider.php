<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\ObjectShapeHelper;
use CalebDW\MagoLaravel\Support\ValidationHelper;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Mago\Sdk\Analyzer\Assertion\TypeAssertion;
use Mago\Sdk\Analyzer\Assertion\TypeAssertionKind;
use Mago\Sdk\Analyzer\AssertionProviderContext;
use Mago\Sdk\Analyzer\InvocationAssertions;
use Mago\Sdk\Analyzer\MethodAssertionProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ObjectProperty;

use function array_filter;
use function array_values;
use function is_a;

/**
 * Types `$request->title` after `$request->validate(['title' => 'required|string'])`.
 */
final class ValidateAssertionProvider implements MethodAssertionProvider
{
    public function __construct(
        private readonly ValidationHelper $validation,
    ) {}

    public function getTargets(): array
    {
        return [
            MethodTarget::exact(Request::class, 'validate'),
            MethodTarget::exact(Request::class, 'validateWithBag'),
            MethodTarget::exact(ValidatesRequests::class, 'validate'),
            MethodTarget::exact(ValidatesRequests::class, 'validateWithBag'),
        ];
    }

    public function getAssertions(AssertionProviderContext $context): ?InvocationAssertions
    {
        $invocation = $context->invocation;
        $offset = $invocation->name === 'validate' ? 0 : 1;
        $isRequest = is_a($invocation->declaringClass ?? '', Request::class, allow_string: true);
        $request = $isRequest
            ? $invocation->receiverType
            : $invocation->getArgument($offset, '$request', 'request')?->type;
        $rules = $invocation->getArgument($isRequest ? $offset : $offset + 1, '$rules', 'rules')?->type;
        $type =
            $request === null || $rules === null
                ? null
                : self::addInput($request, $this->validation->getInput($rules), $context);

        return (
            $type === null
                ? null
                : new InvocationAssertions([
                    $isRequest ? InvocationAssertions::RECEIVER : '$request' => [
                        new TypeAssertion(TypeAssertionKind::IsType, $type),
                    ],
                ])
        );
    }

    /** @param list<ObjectProperty> $input */
    private static function addInput(Type $request, array $input, AssertionProviderContext $context): ?Type
    {
        $types = [];
        foreach ($request->atomicTypes as $atomicType) {
            $class = $atomicType instanceof NamedObjectType ? $atomicType->name : '';
            // A request only looks at its input for a property it does not have itself.
            $properties = array_filter(
                $input,
                static fn(ObjectProperty $property): bool => !$context->codebase->propertyExists(
                    $class,
                    '$' . $property->name,
                ),
            );
            if (
                $properties === []
                || !$atomicType instanceof NamedObjectType
                || !is_a($class, Request::class, allow_string: true)
            ) {
                return null;
            }

            $types[] = ObjectShapeHelper::add($atomicType, array_values($properties), $context->types);
        }

        return TypeParser::union(...$types);
    }
}
