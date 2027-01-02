<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Mago\Sdk\Analyzer\Type;
use Throwable;

/**
 * Knows the class of your dates, which `Date::use(CarbonImmutable::class)` changes.
 */
final class DateHelper
{
    public static function getType(): Type
    {
        try {
            return TypeParser::plainObject(Date::now()::class);
        } catch (Throwable) {
            return TypeParser::plainObject(Carbon::class);
        }
    }
}
