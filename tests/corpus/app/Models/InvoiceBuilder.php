<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

/** @extends Builder<Invoice> */
final class InvoiceBuilder extends Builder
{
    public function paid(): static
    {
        return $this->where('paid', true);
    }
}
