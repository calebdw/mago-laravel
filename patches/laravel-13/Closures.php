<?php

namespace Carbon;

class CarbonPeriod extends \Carbon\DatePeriodBase implements \Countable, \JsonSerializable, \Carbon\Constants\UnitValue
{
    /**
     * @return \Iterator<int, \Carbon\CarbonInterface>
     */
    public function getIterator(): \Generator
    {
    }
}
namespace Illuminate\Http\Concerns;

trait InteractsWithFlashData
{
    /**
     * Retrieve an old input item.
     *
     * @param  string|null  $key
     * @param  \Illuminate\Database\Eloquent\Model|string|array|null  $default
     * @return ($key is null ? array<array-key, mixed> : array|string|null)
     */
    public function old($key = null, $default = null)
    {
    }
}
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
    /**
     * "Extend" an abstract type in the container.
     *
     * @template TAbstract
     * @param  class-string<TAbstract>|string  $abstract
     * @param  (\Closure(TAbstract, \Illuminate\Foundation\Application): mixed)  $closure
     * @return void
     *
     * @throws \InvalidArgumentException
     */
    public function extend($abstract, \Closure $closure)
    {
    }
    /**
     * Register a new resolving callback.
     *
     * @template TAbstract
     * @param  \Closure|class-string<TAbstract>|string  $abstract
     * @param  (\Closure(TAbstract, \Illuminate\Foundation\Application): mixed)|null  $callback
     * @return void
     */
    public function resolving($abstract, ?\Closure $callback = null)
    {
    }
    /**
     * Register a new after resolving callback for all types.
     *
     * @template TAbstract
     * @param  \Closure|class-string<TAbstract>|string  $abstract
     * @param  (\Closure(TAbstract, \Illuminate\Foundation\Application): mixed)|null  $callback
     * @return void
     */
    public function afterResolving($abstract, ?\Closure $callback = null)
    {
    }
}
namespace Illuminate\Support;

abstract class ServiceProvider
{
    /**
     * Setup an after resolving listener, or fire immediately if already resolved.
     *
     * @template TAbstract
     * @param  class-string<TAbstract>|string  $name
     * @param  (callable(TAbstract, \Illuminate\Foundation\Application): mixed)  $callback
     * @return void
     */
    protected function callAfterResolving($name, $callback)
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
