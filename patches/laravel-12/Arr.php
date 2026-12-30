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
}
class ItemNotFoundException extends \RuntimeException
{
}
class MultipleItemsFoundException extends \RuntimeException
{
}
