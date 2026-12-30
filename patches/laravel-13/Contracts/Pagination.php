<?php

namespace Illuminate\Contracts\Pagination;

/**
 * @template TKey of array-key
 * @template TValue
 */
interface Paginator
{
}
/**
 * @template TKey of array-key
 * @template TValue
 *
 * @extends Paginator<TKey, TValue>
 */
interface LengthAwarePaginator extends \Illuminate\Contracts\Pagination\Paginator
{
}
/**
 * @template TKey of array-key
 * @template TValue
 */
interface CursorPaginator
{
}
