<?php

declare(strict_types=1);

use App\Models\Review;

/** Relations without generics, or without a type at all. */
function plain_relations(Review $review): void
{
    \Mago\confirm($review->author, 'App\Models\User|null');
    \Mago\confirm(
        $review->author(),
        'Illuminate\Database\Eloquent\Relations\BelongsTo<App\Models\User, App\Models\Review, App\Models\User|null>',
    );
    \Mago\confirm($review->author()->first(), 'App\Models\User|null');
    \Mago\confirm($review->author?->email, 'null|string');
    \Mago\confirm($review->editor, 'App\Models\User');
    \Mago\confirm($review->posts, 'App\Models\PostCollection<int, App\Models\Post>');
    \Mago\confirm($review->posts()->firstOrFail()->title, 'string');
    \Mago\confirm($review->subject, 'Illuminate\Database\Eloquent\Model|null');
    \Mago\confirm($review->posts_count, 'non-negative-int');
}
