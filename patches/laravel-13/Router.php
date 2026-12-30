<?php

namespace Illuminate\Routing;

class Router implements \Illuminate\Contracts\Routing\BindingRegistrar, \Illuminate\Contracts\Routing\Registrar
{
    /**
     * Register a new route that returns a view.
     *
     * @param  string  $uri
     * @param  string  $view
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return \Illuminate\Routing\Route
     */
    public function view($uri, $view, $data = [], int $status = 200, array $headers = [])
    {
    }
}
