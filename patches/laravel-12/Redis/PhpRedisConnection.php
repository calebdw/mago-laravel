<?php

namespace Illuminate\Redis\Connections;

/** @mixin \Redis */
class PhpRedisConnection extends \Illuminate\Redis\Connections\Connection implements \Illuminate\Contracts\Redis\Connection
{
    /**
     * @return ($callback is null ? \Redis|false : array<int, mixed>|\Redis|false)
     */
    public function pipeline(?callable $callback = null)
    {
    }
    /**
     * @return ($callback is null ? \Redis|false : array<int, mixed>|\Redis|false)
     */
    public function transaction(?callable $callback = null)
    {
    }
}
