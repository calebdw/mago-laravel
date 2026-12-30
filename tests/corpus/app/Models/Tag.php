<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tag extends Model
{
    /** @var list<string> */
    protected $fillable = ['name'];

    /** @var string[] */
    protected $hidden = ['secret'];

    /**
     * @mago-expect analysis:incompatible-property-type
     *
     * @var int
     */
    protected $visible = 1;

    public static function find(int $id): string
    {
        return 'tag-' . $id;
    }

    /** @return BelongsToMany<User, $this, Follow> */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(Follow::class);
    }

    /** @return HasOne<Post, $this> */
    public function latest(): HasOne
    {
        return $this->hasOne(Post::class);
    }
}
