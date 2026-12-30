<?php

declare(strict_types=1);

namespace Corpus;

use Carbon\CarbonInterface;
use Faker\Generator;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Session\SessionManager;

function delegates(Application $app, Generator $faker, SessionManager $session, CarbonInterface $date): void
{
    \Mago\confirm($app->isProduction(), 'bool');
    \Mago\confirm($session->getId(), 'string');
    \Mago\confirm($date->toShopDate(), 'string');
    \Mago\confirm($faker->stateAbbr(), 'mixed');
    \Mago\confirm(fake()->secondaryAddress(), 'mixed');
    \Mago\confirm($date->onlyDuringAnalysis(), 'bool');

    // @mago-expect analysis:non-documented-method
    $faker->nope();
    // @mago-expect analysis:non-existent-method
    $app->nope();
}
