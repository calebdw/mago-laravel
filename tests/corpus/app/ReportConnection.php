<?php

declare(strict_types=1);

namespace App;

use Illuminate\Database\SQLiteConnection;

final class ReportConnection extends SQLiteConnection
{
    public function query(): ReportQuery
    {
        return new ReportQuery($this, $this->getQueryGrammar(), $this->getPostProcessor());
    }
}
