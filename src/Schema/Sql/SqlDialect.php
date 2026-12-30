<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Schema\Sql;

enum SqlDialect
{
    case MySql;
    case Postgres;
}
