<?php

declare(strict_types=1);

use App\Models\Review;

/** The table is in the dump of `mysql`, while the default connection is `sqlite`. */
function schema_dump(Review $review): void
{
    \Mago\confirm($review->rating, 'int');
    \Mago\confirm($review->body, 'null|string');
}

/** Without a cast, Laravel still converts dates and booleans when it saves them. */
function schema_dump_writes(Review $review): void
{
    $review->handled_at = now();
    $review->handled_at = null;
    $review->rating = true;
    // @mago-expect analysis:invalid-property-assignment-value
    $review->kind = now();
    // @mago-expect analysis:invalid-property-assignment-value
    $review->rating = 'five';
    // @mago-expect analysis:invalid-property-assignment-value
    $review->body = [];
}
