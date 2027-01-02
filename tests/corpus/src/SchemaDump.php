<?php

declare(strict_types=1);

use App\Models\Review;

/** The table is in the dump of `mysql`, while the default connection is `sqlite`. */
function schema_dump(Review $review): void
{
    \Mago\confirm($review->rating, 'int');
    \Mago\confirm($review->body, 'null|string');
}
