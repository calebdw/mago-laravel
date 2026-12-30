<?php

namespace Illuminate\Http;

class Request extends \Symfony\Component\HttpFoundation\Request implements \Illuminate\Contracts\Support\Arrayable, \ArrayAccess
{
    /**
     * Retrieve a header from the request.
     *
     * @template TDefault of string|array<string, string>|null
     *
     * @param  string|null  $key
     * @param  TDefault $default
     *
     * @return ($key is null ? array<string, array<int, string|null>> : string|TDefault)
     */
    public function header($key = null, $default = null)
    {
    }
}
