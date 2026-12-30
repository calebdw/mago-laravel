<?php

namespace Illuminate\Support\Facades;

abstract class Facade
{
}
/**
 * @mixin \Illuminate\Redis\Connections\Connection
 * @mixin \Redis
 * @mixin \Illuminate\Redis\RedisManager
 */
class Redis extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Cache\CacheManager
 * @mixin \Illuminate\Cache\Repository
 */
class Cache extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Database\DatabaseManager
 * @mixin \Illuminate\Database\Connection
 * @mixin \Illuminate\Database\ConnectionInterface
 */
class DB extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Database\Schema\Builder
 */
class Schema extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Contracts\Events\Dispatcher
 * @mixin \Illuminate\Support\Testing\Fakes\EventFake
 */
class Event extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Queue\QueueManager
 * @mixin \Illuminate\Queue\Queue
 */
class Queue extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Log\Logger
 */
class Log extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Http\Request
 */
class Request extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Foundation\Console\Kernel
 */
class Artisan extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Cookie\CookieJar
 */
class Cookie extends \Illuminate\Support\Facades\Facade
{
    /**
     * Retrieve a cookie from the request.
     *
     * @template TDefault
     * @param  string|null  $key
     * @param  TDefault  $default
     * @return ($key is null ? array<string, string> : string|TDefault)
     */
    public static function get($key = null, $default = null)
    {
    }
}
/**
 * @mixin \Illuminate\Config\Repository
 */
class Config extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Http\Client\Factory
 */
class Http extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\View\Factory
 */
class View extends \Illuminate\Support\Facades\Facade
{
}
/**
 * @mixin \Illuminate\Routing\Router
 */
class Route extends \Illuminate\Support\Facades\Facade
{
}
