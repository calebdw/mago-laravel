<?php

namespace Illuminate\Contracts\Container;

/** */
interface Container extends \Psr\Container\ContainerInterface
{
    /**
     * Register a binding with the container.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @param  bool  $shared
     * @return void
     */
    public function bind($abstract, $concrete = null, $shared = false);
    /**
     * Register a binding if it hasn't already been registered.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @param  bool  $shared
     * @return void
     */
    public function bindIf($abstract, $concrete = null, $shared = false);
    /**
     * Register a shared binding in the container.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @return void
     */
    public function singleton($abstract, $concrete = null);
    /**
     * Register a shared binding if it hasn't already been registered.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @return void
     */
    public function singletonIf($abstract, $concrete = null);
    /**
     * Register a scoped binding in the container.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @return void
     */
    public function scoped($abstract, $concrete = null);
    /**
     * Register a scoped binding if it hasn't already been registered.
     *
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string  $abstract
     * @param  (\Closure(\Illuminate\Foundation\Application, array<array-key, mixed>): mixed)|string|null  $concrete
     * @return void
     */
    public function scopedIf($abstract, $concrete = null);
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
    public function extend($abstract, \Closure $closure);
    /**
     * Register a new resolving callback.
     *
     * @template TAbstract
     * @param  \Closure|class-string<TAbstract>|string  $abstract
     * @param  (\Closure(TAbstract, \Illuminate\Foundation\Application): mixed)|null  $callback
     * @return void
     */
    public function resolving($abstract, ?\Closure $callback = null);
    /**
     * Register a new after resolving callback.
     *
     * @template TAbstract
     * @param  \Closure|class-string<TAbstract>|string  $abstract
     * @param  (\Closure(TAbstract, \Illuminate\Foundation\Application): mixed)|null  $callback
     * @return void
     */
    public function afterResolving($abstract, ?\Closure $callback = null);
}
namespace Illuminate\Contracts\Foundation;

interface Application extends \Illuminate\Contracts\Container\Container
{
}
