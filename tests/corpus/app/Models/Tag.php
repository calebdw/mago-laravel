<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tag extends Model
{
    public static function find(int $id): string
    {
        return 'tag-' . $id;
    }

    /** @return HasOne<Post, $this> */
    public function latest(): HasOne
    {
        return $this->hasOne(Post::class);
    }
}
