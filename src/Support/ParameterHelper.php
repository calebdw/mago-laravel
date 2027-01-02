<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Syntax\CallArgument;

use function array_slice;
use function in_array;
use function ltrim;

/**
 * Finds which parameter an argument is for, and which ones got none.
 */
final class ParameterHelper
{
    /** @param list<ParameterMetadata> $parameters */
    public static function find(array $parameters, CallArgument $argument, int $position): ?ParameterMetadata
    {
        $last = array_slice($parameters, offset: -1)[0] ?? null;
        $variadic = $last?->flags->contains(MetadataFlags::VARIADIC) === true ? $last : null;
        if ($argument->name === null) {
            return $parameters[$position] ?? $variadic;
        }

        foreach ($parameters as $parameter) {
            if (ltrim($parameter->name, characters: '$') === $argument->name) {
                return $parameter;
            }
        }

        return $variadic;
    }

    /**
     * @param list<ParameterMetadata> $parameters
     * @param list<string> $given
     *
     * @return list<string>
     */
    public static function getMissing(array $parameters, array $given): array
    {
        $missing = [];
        foreach ($parameters as $parameter) {
            if (
                $parameter->flags->contains(MetadataFlags::HAS_DEFAULT)
                || $parameter->flags->contains(MetadataFlags::VARIADIC)
                || in_array($parameter->name, $given, strict: true)
            ) {
                continue;
            }

            $missing[] = $parameter->name;
        }

        return $missing;
    }
}
