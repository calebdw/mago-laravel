<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ClassLikeStringType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;

use function count;

/**
 * Types `$this->belongsToMany(User::class)->using(Membership::class)->as('membership')`.
 *
 * Mago does not read the `@phpstan-this-out` of a patch, which says the same.
 */
final class PivotProvider implements MethodReturnTypeProvider
{
    public function getTargets(): array
    {
        return [MethodTarget::exact(BelongsToMany::class, 'using'), MethodTarget::exact(BelongsToMany::class, 'as')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        $relation = $invocation->receiverType->atomicTypes[0] ?? null;
        $parameters = $relation instanceof NamedObjectType ? $relation->parameters ?? [] : [];
        if (!$relation instanceof NamedObjectType || count($parameters) !== 4) {
            return null;
        }

        $isPivot = $invocation->name === 'using';
        $argument = $isPivot ? $this->getPivot($invocation) : $this->getAccessor($invocation);
        if ($argument === null) {
            return null;
        }

        return Type::namedObject(
            $relation->name,
            $parameters[0],
            $parameters[1],
            $isPivot ? $argument : $parameters[2],
            $isPivot ? $parameters[3] : $argument,
        );
    }

    private function getPivot(Invocation $invocation): ?Type
    {
        $class = $invocation->getArgument(0, '$class', 'class')?->type?->atomicTypes[0] ?? null;
        $refinement = $class instanceof ScalarType ? $class->refinement : null;

        return $refinement instanceof ClassLikeStringType && ($refinement->literal ?? '') !== ''
            ? Type::namedObject($refinement->literal)
            : null;
    }

    private function getAccessor(Invocation $invocation): ?Type
    {
        $name = $invocation->getArgument(0, '$accessor', 'accessor')?->type?->getLiteralString();

        return $name === null ? null : Type::literalString($name);
    }
}
