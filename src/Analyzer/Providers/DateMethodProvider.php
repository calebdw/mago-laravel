<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\DateHelper;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Database\Eloquent\Concerns\HasAttributes;
use Illuminate\Database\Eloquent\Concerns\HasTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Fluent;
use Illuminate\Support\Stringable;
use Illuminate\Support\Traits\InteractsWithData;
use Illuminate\Support\UriQueryString;
use Illuminate\Support\ValidatedInput;
use Illuminate\View\ComponentAttributeBag;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

use function in_array;
use function str_starts_with;

/**
 * Types `$request->date('starts_at')` and `Date::parse('today')` with the class given to `Date::use()`.
 */
final class DateMethodProvider implements MethodReturnTypeProvider
{
    private const array FACADE = [
        'create',
        'createFromDate',
        'createFromFormat',
        'createFromTime',
        'createFromTimeString',
        'createFromTimestamp',
        'createFromTimestampMs',
        'createFromTimestampUTC',
        'createMidnightDate',
        'createSafe',
        'getTestNow',
        'instance',
        'make',
        'now',
        'parse',
        'today',
        'tomorrow',
        'yesterday',
    ];

    private const array METHODS = [
        'asDate' => [HasAttributes::class, Model::class],
        'asDateTime' => [HasAttributes::class, Model::class],
        'date' => [
            ComponentAttributeBag::class,
            Fluent::class,
            InteractsWithData::class,
            Request::class,
            UriQueryString::class,
            ValidatedInput::class,
        ],
        'freshTimestamp' => [HasTimestamps::class, Model::class],
        'nextRunDate' => [Event::class],
        'toDate' => [Stringable::class],
    ];

    private const array NULLABLE = ['createfromformat', 'createsafe', 'date', 'gettestnow', 'make'];

    public function getTargets(): array
    {
        $targets = [];
        foreach (self::FACADE as $method) {
            $targets[] = MethodTarget::exact(Date::class, $method);
        }

        foreach (self::METHODS as $method => $classes) {
            foreach ($classes as $class) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        if (!str_starts_with($invocation->declaringClass ?? 'Illuminate\\', 'Illuminate\\')) {
            return null;
        }

        $type = DateHelper::getType();

        return in_array($invocation->name, self::NULLABLE, strict: true) ? TypeParser::nullable($type) : $type;
    }
}
