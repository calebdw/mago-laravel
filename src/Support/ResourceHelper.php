<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Http\Resources\Json\JsonResource;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function is_a;

/**
 * Finds the model that an API or Nova resource wraps.
 */
final class ResourceHelper
{
    public const NOVA = 'Laravel\Nova\Resource';

    public function __construct(
        private readonly ExtendsHelper $extends,
    ) {}

    /** @return list<string> */
    public function getWrapped(string $class, Codebase $codebase): array
    {
        $wrapped = [];
        foreach ([JsonResource::class, self::NOVA] as $ancestor) {
            $argument = is_a($class, $ancestor, allow_string: true)
                ? $this->extends->getArgument($class, $ancestor)
                : null;
            if ($argument !== null && $codebase->classLikeExists($argument)) {
                $wrapped[] = $argument;
            }
        }

        foreach ($codebase->getClass($class)->mixins ?? [] as $mixin) {
            foreach ($mixin->atomicTypes as $atomicType) {
                if (!$atomicType instanceof NamedObjectType) {
                    continue;
                }

                $wrapped[] = $atomicType->name;
            }
        }

        return $wrapped;
    }
}
