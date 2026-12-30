<?php

namespace Illuminate\Container;

class Container implements \ArrayAccess, \Illuminate\Contracts\Container\Container
{
    /**
     * Register a binding with the container.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @param  bool  $shared
     * @return void
     *
     * @throws \TypeError
     * @throws ReflectionException
     */
    public function bind($abstract, $concrete = null, $shared = false)
    {
    }
    /**
     * Register a binding if it hasn't already been registered.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @param  bool  $shared
     * @return void
     */
    public function bindIf($abstract, $concrete = null, $shared = false)
    {
    }
    /**
     * Register a shared binding in the container.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @return void
     */
    public function singleton($abstract, $concrete = null)
    {
    }
    /**
     * Register a shared binding if it hasn't already been registered.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @return void
     */
    public function singletonIf($abstract, $concrete = null)
    {
    }
    /**
     * Register a scoped binding in the container.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @return void
     */
    public function scoped($abstract, $concrete = null)
    {
    }
    /**
     * Register a scoped binding if it hasn't already been registered.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @return void
     */
    public function scopedIf($abstract, $concrete = null)
    {
    }
}
namespace Illuminate\Validation\Rules;

trait DatabaseRule
{
    /**
     * Set a "where" constraint on the query.
     *
     * @param  (\Closure(\Illuminate\Database\Query\Builder): mixed)|string  $column
     * @param  \Illuminate\Contracts\Support\Arrayable|\UnitEnum|\Closure|array|string|int|float|bool|null  $value
     * @return $this
     */
    public function where($column, $value = null)
    {
    }
    /**
     * Register a custom query callback.
     *
     * @param  (\Closure(\Illuminate\Database\Query\Builder): mixed)  $callback
     * @return $this
     */
    public function using(\Closure $callback)
    {
    }
}
namespace Illuminate\Mail;

class Mailer implements \Illuminate\Contracts\Mail\Mailer, \Illuminate\Contracts\Mail\MailQueue
{
    /**
     * Send a new message using a view.
     *
     * @param  \Illuminate\Contracts\Mail\Mailable|string|array  $view
     * @param  array  $data
     * @param  (\Closure(\Illuminate\Mail\Message): mixed)|string|null  $callback
     * @return \Illuminate\Mail\SentMessage|null
     */
    public function send($view, array $data = [], $callback = null)
    {
    }
}
