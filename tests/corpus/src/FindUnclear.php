<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\Review;
use Illuminate\Http\Request;

/** An id that could be anything is taken for a single one. */
function find_unclear(Request $request, Review $review, mixed $id): void
{
    \Mago\confirm(Post::find($request->route('post')), 'App\Models\Post|null');
    \Mago\confirm(Post::query()->withTrashed()->find($request->route('post')), 'App\Models\Post|null');
    \Mago\confirm(Post::findOrFail($request->route('post')), 'App\Models\Post');
    \Mago\confirm($review->posts()->find($id), 'App\Models\Post|null');
    \Mago\confirm($review->posts()->find([1, 2]), 'App\Models\PostCollection<int, App\Models\Post>');
}
