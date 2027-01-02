<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Topic extends Model
{
    use Concerns\Counts;
    use Concerns\Nests;

    public const string COUNTED = 'title';
}
