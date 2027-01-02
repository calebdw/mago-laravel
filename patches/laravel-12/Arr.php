<?php

namespace Illuminate\Support;

class Arr
{
    /**
     * @template TKey of array-key
     * @template TValue
     * @param array<TKey, TValue> $array
     * @param callable(TValue, TKey): bool $callback
     * @return bool
     */
    public static function every($array, callable $callback)
    {
    }
    /**
     * @template TKey of array-key
     * @template TValue
     * @param array<TKey, TValue> $array
     * @param callable(TValue, TKey): bool $callback
     * @return bool
     */
    public static function some($array, callable $callback)
    {
    }
    /**
     * Get a value from the array, and remove it.
     *
     * @template TArray of array
     * @param TArray $array
     * @param string|int $key
     * @param mixed $default
     * @return mixed
     * @param-out TArray $array
     */
    public static function pull(&$array, $key, $default = null)
    {
    }
    /**
     * @template TKey of array-key
     * @template TValue
     * @param  array<TKey, TValue>  $array
     * @param  int|null  $number
     * @param  bool  $preserveKeys
     * @return ($number is null ? TValue : ($preserveKeys is true ? array<TKey, TValue> : list<TValue>))
     *
     * @throws \InvalidArgumentException
     */
    public static function random($array, $number = null, $preserveKeys = false)
    {
    }
    /**
     * @template TKey of array-key
     * @template TValue
     * @param  array<TKey, TValue>  $array
     * @param  (callable(TValue, TKey): bool)|null  $callback
     * @return TValue
     *
     * @throws \Illuminate\Support\ItemNotFoundException
     * @throws \Illuminate\Support\MultipleItemsFoundException
     */
    public static function sole($array, $callback = null)
    {
    }
    /**
     * Run a map over each of the items in the array.
     *
     * @template TKey of array-key
     * @template TValue
     * @template TMapped
     * @param  array<TKey, TValue>  $array
     * @param  (callable(TValue, TKey): TMapped)  $callback
     * @return ($array is list<mixed> ? list<TMapped> : array<TKey, TMapped>)
     */
    public static function map(array $array, callable $callback)
    {
    }
    /**
     * Run an associative map over each of the items.
     *
     * The callback should return an associative array with a single key/value pair.
     *
     *
     * @template TKey of array-key
     * @template TValue
     * @template TMapWithKeysKey of array-key
     * @template TMapWithKeysValue
     * @param  array<TKey, TValue>  $array
     * @param  (callable(TValue, TKey): array<TMapWithKeysKey, TMapWithKeysValue>)  $callback
     * @return array<TMapWithKeysKey, TMapWithKeysValue>
     */
    public static function mapWithKeys(array $array, callable $callback)
    {
    }
    /**
     * Run a map over each nested chunk of items.
     *
     * @template TValue
     *
     * @template TKey of array-key
     * @template TMapped
     * @param  array<TKey, array<array-key, mixed>>  $array
     * @param  (callable(mixed...): TMapped)  $callback
     * @return array<TKey, TMapped>
     */
    public static function mapSpread(array $array, callable $callback)
    {
    }
    /**
     * Key an associative array by a field or using a callback.
     *
     * @template TValue
     * @param  iterable<mixed, TValue>  $array
     * @param  (callable(TValue, array-key): mixed)|array<array-key, mixed>|string  $keyBy
     * @return array
     */
    public static function keyBy($array, $keyBy)
    {
    }
    /**
     * Pluck an array of values from an array.
     *
     * @template TValue
     * @param  iterable<mixed, TValue>  $array
     * @param  (\Closure(TValue): mixed)|array<array-key, mixed>|string|int|null  $value
     * @param  (\Closure(TValue): mixed)|array<array-key, mixed>|string|null  $key
     * @return array
     */
    public static function pluck($array, $value, $key = null)
    {
    }
    /**
     * Filter the array using the given callback.
     *
     *
     * @template TKey of array-key
     * @template TValue
     * @param  array<TKey, TValue>  $array
     * @param  (callable(TValue, TKey): bool)  $callback
     * @return array<TKey, TValue>
     */
    public static function where($array, callable $callback)
    {
    }
    /**
     * Filter the array using the negation of the given callback.
     *
     *
     * @template TKey of array-key
     * @template TValue
     * @param  array<TKey, TValue>  $array
     * @param  (callable(TValue, TKey): bool)  $callback
     * @return array<TKey, TValue>
     */
    public static function reject($array, callable $callback)
    {
    }
    /**
     * Sort the array using the given callback or "dot" notation.
     *
     *
     * @template TKey of array-key
     * @template TValue
     * @param  array<TKey, TValue>  $array
     * @param  callable|string|null|array<int, (callable(TValue, TValue): -1|0|1)|array{string, 'asc'|'desc'}>  $callback
     * @return array<TKey, TValue>
     */
    public static function sort($array, $callback = null)
    {
    }
    /**
     * Sort the array in descending order using the given callback or "dot" notation.
     *
     *
     * @template TKey of array-key
     * @template TValue
     * @param  array<TKey, TValue>  $array
     * @param  callable|string|null|array<int, (callable(TValue, TValue): -1|0|1)|array{string, 'asc'|'desc'}>  $callback
     * @return array<TKey, TValue>
     */
    public static function sortDesc($array, $callback = null)
    {
    }
    /**
     * Shuffle the given array and return the result.
     *
     * @template TValue
     * @param  array<array-key, TValue>  $array
     * @return list<TValue>
     */
    public static function shuffle($array)
    {
    }
    /**
     * Take the first or last {$limit} items from an array.
     *
     * @template TKey of array-key
     * @template TValue
     * @param  array<TKey, TValue>  $array
     * @param  int  $limit
     * @return array<TKey, TValue>
     */
    public static function take($array, $limit)
    {
    }
}
class ItemNotFoundException extends \RuntimeException
{
}
class MultipleItemsFoundException extends \RuntimeException
{
}
