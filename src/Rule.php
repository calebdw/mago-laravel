<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel;

/**
 * The rules an application can turn on, named as they are in phpstan-laravel.
 */
enum Rule: string
{
    /** Reports `$user->where()`. */
    case ModelForwardingToBuilder = 'laravel-model-forwarding-to-builder';

    /** Reports `User::where()`. */
    case ModelStaticForwardingToBuilder = 'laravel-model-static-forwarding-to-builder';

    /** Reports `User::with('psots')`. */
    case RelationExistence = 'laravel-relation-existence';

    /** Reports `Storage::disk('s4')`. */
    case UndefinedConfigName = 'laravel-undefined-config-name';

    /** Reports `$this->option('foce')` in a command. */
    case UndefinedCommandInput = 'laravel-undefined-command-input';

    /** Reports `User::make()`. */
    case ModelMake = 'laravel-model-make';
}
