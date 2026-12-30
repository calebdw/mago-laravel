<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Comment extends Model
{
    protected static string $builder = PostBuilder::class;

    protected static string $collectionClass = PostCollection::class;
}
