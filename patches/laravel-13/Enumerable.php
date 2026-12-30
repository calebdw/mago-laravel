<?php

namespace Illuminate\Support;

/**
 * @template TKey of array-key
 * @template TValue
 *
 * @extends \IteratorAggregate<TKey, TValue>
 * @extends \Illuminate\Contracts\Support\Arrayable<TKey, TValue>
 */
interface Enumerable extends \Illuminate\Contracts\Support\Arrayable, \Countable, \IteratorAggregate, \Illuminate\Contracts\Support\Jsonable, \JsonSerializable
{
    /**
     * Search the collection for a given value and return the corresponding key if successful.
     *
     * @param  TValue|callable(TValue, TKey): bool  $value
     * @param  bool  $strict
     * @return (TKey is int ? int|false : string|false)
     */
    public function search($value, $strict = false);
    /**
     * Create a collection by using this collection for keys and another for its values.
     *
     * @template TCombineValue
     *
     * @param  \Illuminate\Contracts\Support\Arrayable<array-key, TCombineValue>|iterable<array-key, TCombineValue>  $values
     * @return static<array-key, TCombineValue>
     */
    public function combine($values);
    /**
     * Chunk the collection into chunks with a callback.
     *
     * @param  callable(TValue, TKey, static<TKey, TValue>): bool  $callback
     * @return static<int, static<TKey, TValue>>
     */
    public function chunkWhile(callable $callback);
    /**
     * Get the values of a given key.
     *
     * @template TPluckValueReturn = mixed
     * @template TPluckKeyReturn of array-key = array-key
     * @param  int|string|array<array-key, string>|(\Closure(TValue): TPluckValueReturn)|null  $value
     * @param  string|array<array-key, string>|(\Closure(TValue): TPluckKeyReturn)|null  $key
     * @return static<TPluckKeyReturn, TPluckValueReturn>
     */
    public function pluck($value, $key = null);
}
