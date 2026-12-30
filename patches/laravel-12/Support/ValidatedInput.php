<?php

namespace Illuminate\Support;

/**
 * @template TData of array = array<string, mixed>
 */
class ValidatedInput implements \Illuminate\Contracts\Support\ValidatedData
{
    /**
     * @param  mixed  $keys
     * @return TData
     */
    public function all($keys = null)
    {
    }
    /**
     * @return TData
     */
    public function toArray()
    {
    }
}
