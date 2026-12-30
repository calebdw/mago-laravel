<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function is_a;

/**
 * Finds the model that `with()`, `load()` and the like take their relations from.
 */
final class LoadedModelHelper
{
    public function __construct(
        private readonly BuilderCallHelper $calls,
    ) {}

    public function get(NamedObjectType $receiver, Codebase $codebase): ?NamedObjectType
    {
        if (!is_a($receiver->name, Collection::class, allow_string: true)) {
            return $this->calls->getModel($receiver, $codebase);
        }

        $model = $receiver->parameters[1]->atomicTypes[0] ?? null;

        return $model instanceof NamedObjectType && is_a($model->name, Model::class, allow_string: true)
            ? $model
            : null;
    }
}
