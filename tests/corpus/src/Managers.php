<?php

declare(strict_types=1);

namespace Corpus;

use App\Payments\PaymentManager;
use Illuminate\Hashing\HashManager;

function managers(PaymentManager $payments, HashManager $hashes, string $name): void
{
    \Mago\confirm($payments->driver(), 'App\Payments\Gateway');
    \Mago\confirm($payments->driver('gift-card'), 'App\Payments\CardGateway');
    \Mago\confirm($payments->driver($name), 'mixed');
    \Mago\confirm($payments->driver('cash'), 'mixed');
    \Mago\confirm($payments->charge(5), 'bool');
    \Mago\confirm($hashes->driver('argon'), 'Illuminate\Hashing\ArgonHasher');
}
