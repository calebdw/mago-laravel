<?php

declare(strict_types=1);

namespace App\Payments;

interface Gateway
{
    public function charge(int $amount): bool;
}
