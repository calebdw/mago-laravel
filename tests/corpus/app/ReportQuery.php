<?php

declare(strict_types=1);

namespace App;

use Illuminate\Database\Query\Builder;

final class ReportQuery extends Builder
{
    /** @return $this */
    public function forQuarter(int $quarter): static
    {
        return $this->where('quarter', $quarter);
    }
}
