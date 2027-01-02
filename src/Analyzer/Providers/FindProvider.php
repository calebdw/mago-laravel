<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\BuilderCallHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AnyObjectType;
use Mago\Sdk\Analyzer\Type\MixedType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function count;

/**
 * Takes an id that could be anything, such as `$request->route('user')`, for a
 * single one. It could be a list of them, but then nearly every `find()` would
 * have to be checked for a collection.
 */
final class FindProvider implements MethodReturnTypeProvider
{
    public function __construct(
        private readonly BuilderCallHelper $calls,
    ) {}

    public function getTargets(): array
    {
        $targets = [];
        foreach ([ModelCallProvider::QUERIES, Builder::class] as $class) {
            foreach (['find', 'findOrFail', 'findOrNew'] as $method) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        $targets[] = MethodTarget::exact(BelongsToMany::class, 'find');
        $targets[] = MethodTarget::exact(HasOneOrManyThrough::class, 'find');

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $id = $context->invocation->getArgument(0, '$id', 'id')?->type;
        $receivers = $context->invocation->receiverType->atomicTypes ?? [];
        if ($id === null || !self::isUnclear($id) || count($receivers) !== 1) {
            return null;
        }

        $model = $receivers[0] instanceof NamedObjectType
            ? $this->calls->getModel($receivers[0], $context->codebase)
            : null;
        if ($model === null) {
            return null;
        }

        $type = Type::fromAtomic($model);

        return $context->invocation->name === 'find' ? TypeParser::nullable($type) : $type;
    }

    private static function isUnclear(Type $id): bool
    {
        foreach ($id->atomicTypes as $type) {
            if ($type instanceof MixedType || $type instanceof AnyObjectType) {
                return true;
            }
        }

        return false;
    }
}
