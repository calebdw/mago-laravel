<?php

declare(strict_types=1);

namespace App\Payments;

use Illuminate\Support\Manager;

final class PaymentManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return 'card';
    }

    protected function createCardDriver(): Gateway
    {
        return new CardGateway();
    }

    protected function createGiftCardDriver(): CardGateway
    {
        return new CardGateway();
    }
}
