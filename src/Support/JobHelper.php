<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\SerializesModels;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\Visibility;

use function in_array;
use function is_a;
use function ltrim;
use function strcasecmp;
use function strtolower;

/**
 * Knows how a queued job is set up, parents and traits included.
 */
final class JobHelper
{
    /** @param class-string $trait */
    public static function usesTrait(ClassLikeMetadata $job, string $trait): bool
    {
        return in_array(strtolower($trait), $job->usedTraits, strict: true);
    }

    /** Whether it gets data that Laravel does not look at when it compares two unique jobs. */
    public static function needsUniqueId(ClassLikeMetadata $job, Codebase $codebase): bool
    {
        if (
            self::hasMember($job, 'uniqueId', $codebase)
            || $codebase->getDeclaringMethod($job->name, 'displayName') !== null
        ) {
            return false;
        }

        $isDispatched = self::usesTrait($job, Dispatchable::class);
        foreach ($codebase->getDeclaringMethod($job->name, '__construct')->parameters ?? [] as $parameter) {
            // A listener gets its services there, and no data.
            if ($isDispatched || !self::isObject($parameter->declaredType?->type)) {
                return true;
            }
        }

        return false;
    }

    public static function needsUniqueFor(ClassLikeMetadata $job, Codebase $codebase): bool
    {
        if (self::hasMember($job, 'uniqueFor', $codebase)) {
            return false;
        }

        foreach ($codebase->getMultipleClassLikes([
            $job->name,
            ...$job->parentClasses,
            ...$job->usedTraits,
        ]) as $class) {
            foreach ($class->attributes ?? [] as $attribute) {
                if (strcasecmp(ltrim($attribute->name, characters: '\\'), UniqueFor::class) === 0) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @return list<string> The public properties that go on the queue as a whole model. */
    public static function getSerializedModels(ClassLikeMetadata $job, Codebase $codebase): array
    {
        if (
            self::usesTrait($job, SerializesModels::class)
            || $codebase->getDeclaringMethod($job->name, '__serialize') !== null
            || $codebase->getDeclaringMethod($job->name, '__sleep') !== null
        ) {
            return [];
        }

        $names = [];
        foreach ($codebase->getMultipleClassLikes([$job->name, ...$job->parentClasses]) as $class) {
            foreach ($class->properties ?? [] as $name) {
                $property = $codebase->getDeclaringProperty($job->name, $name);
                if (
                    $property === null
                    || $property->readVisibility !== Visibility::Public
                    || $property->flags->contains(MetadataFlags::STATIC)
                    || in_array($name, $names, strict: true)
                    || !self::isModel($property->type?->type)
                ) {
                    continue;
                }

                $names[] = $name;
            }
        }

        return $names;
    }

    private static function hasMember(ClassLikeMetadata $job, string $name, Codebase $codebase): bool
    {
        return (
            $codebase->getDeclaringMethod($job->name, $name) !== null
            || $codebase->getDeclaringProperty($job->name, '$' . $name) !== null
        );
    }

    private static function isObject(?Type $type): bool
    {
        foreach ($type->atomicTypes ?? [] as $atomicType) {
            if (!$atomicType instanceof NamedObjectType || is_a($atomicType->name, Model::class, allow_string: true)) {
                return false;
            }
        }

        return $type !== null;
    }

    private static function isModel(?Type $type): bool
    {
        $isModel = false;
        foreach ($type->atomicTypes ?? [] as $atomicType) {
            if ($atomicType instanceof SimpleAtomicType && $atomicType->kind === SimpleAtomicTypeKind::Null) {
                continue;
            }

            if (!$atomicType instanceof NamedObjectType || !is_a($atomicType->name, Model::class, allow_string: true)) {
                return false;
            }

            $isModel = true;
        }

        return $isModel;
    }
}
