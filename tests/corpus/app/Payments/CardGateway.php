<?php

declare(strict_types=1);

namespace App\Payments;

final class CardGateway implements Gateway
{
    public function charge(int $amount): bool
    {
        return $amount > 0;
    }
}
