<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;

#[CollectedBy(PostCollection::class)]
#[UseEloquentBuilder(PostBuilder::class)]
class Article extends Model {}
