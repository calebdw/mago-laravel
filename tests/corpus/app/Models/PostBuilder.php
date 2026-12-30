<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class PostBuilder extends Builder
{
    /** @return $this */
    public function popular(int $likes): static
    {
        return $this->where('likes', '>', $likes);
    }

    public function averageLikes(): float
    {
        return 1.5;
    }
}
