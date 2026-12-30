<?php

declare(strict_types=1);

namespace Corpus\Rules;

use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Drafts extends Model
{
    protected $table = 'posts';

    /** @var list<string> */
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    protected $with = ['user:id', 'usr'];

    /** @var list<string> */
    // @mago-expect analysis:laravel/eloquent/laravel-relation-existence
    protected $withCount = ['user as total', 'usrs as total'];

    /** @var list<string> */
    // @mago-expect analysis:laravel/eloquent/laravel-model-appends
    protected $appends = ['summary', 'sumary', 'title'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Attribute<string, never> */
    protected function summary(): Attribute
    {
        return Attribute::get(static fn(): string => '');
    }
}
