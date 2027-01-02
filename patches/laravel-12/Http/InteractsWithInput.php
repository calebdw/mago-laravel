<?php

namespace Illuminate\Http\Concerns;

trait InteractsWithInput
{
    /**
     * Retrieve a query string item from the request.
     *
     * @template TDefault
     * @param  string|null  $key
     * @param  TDefault  $default
     * @return ($key is null ? array : string|array|TDefault)
     */
    public function query($key = null, $default = null)
    {
    }
    /**
     * Retrieve a request payload item from the request.
     *
     * @template TDefault
     * @param  string|null  $key
     * @param  TDefault  $default
     * @return ($key is null ? array : string|array|TDefault)
     */
    public function post($key = null, $default = null)
    {
    }
    /**
     * Retrieve a server variable from the request.
     *
     * @template TDefault
     * @param  string|null  $key
     * @param  TDefault  $default
     * @return ($key is null ? array<string, float|int|list<string>|string> : ($key is 'argv' ? list<string>|TDefault : float|int|string|TDefault))
     */
    public function server($key = null, $default = null)
    {
    }
    /**
     * Retrieve a cookie from the request.
     *
     * @param  string|null  $key
     * @param  string|array|null  $default
     * @return ($key is null ? array<string, string|null> : string|null)
     */
    public function cookie($key = null, $default = null)
    {
    }
    /**
     * Retrieve a header from the request.
     *
     * @param  string|null  $key
     * @param  string|array|null  $default
     * @return ($key is null ? array<string, list<string|null>> : string|null)
     */
    public function header($key = null, $default = null)
    {
    }
}
