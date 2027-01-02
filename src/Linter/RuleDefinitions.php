<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter;

use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\NodeKind;

use function array_values;

/**
 * What the linter rules have in common: they are off until `mago.toml` turns them on.
 */
final class RuleDefinitions
{
    /** Mago only takes settings for the rule of an extension when there is a slash in its code. */
    public const PREFIX = 'laravel/laravel-';

    public static function create(string $code, string $name, string $description, NodeKind ...$targets): RuleDefinition
    {
        return new RuleDefinition(
            self::PREFIX . $code,
            $name,
            $description,
            Level::Warning,
            defaultEnabled: false,
            targets: array_values($targets),
        );
    }
}
