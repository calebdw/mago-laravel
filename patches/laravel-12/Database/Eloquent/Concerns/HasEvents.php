<?php

namespace Illuminate\Database\Eloquent\Concerns;

/** */
trait HasEvents
{
    /**
     * The event map for the model.
     *
     * Allows for object-based events for native Eloquent events.
     *
     * @var array<string, class-string>
     */
    protected $dispatchesEvents = [];
    /**
     * Get the event map for the model.
     *
     * @return array<string, class-string>
     */
    public function dispatchesEvents()
    {
    }
    /**
     * Register a model event with the dispatcher.
     *
     * @param  string  $event
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    protected static function registerModelEvent($event, $callback)
    {
    }
    /**
     * Register a retrieved model event with the dispatcher.
     *
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    public static function retrieved($callback)
    {
    }
    /**
     * Register a saving model event with the dispatcher.
     *
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    public static function saving($callback)
    {
    }
    /**
     * Register a saved model event with the dispatcher.
     *
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    public static function saved($callback)
    {
    }
    /**
     * Register an updating model event with the dispatcher.
     *
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    public static function updating($callback)
    {
    }
    /**
     * Register an updated model event with the dispatcher.
     *
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    public static function updated($callback)
    {
    }
    /**
     * Register a creating model event with the dispatcher.
     *
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    public static function creating($callback)
    {
    }
    /**
     * Register a created model event with the dispatcher.
     *
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    public static function created($callback)
    {
    }
    /**
     * Register a replicating model event with the dispatcher.
     *
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    public static function replicating($callback)
    {
    }
    /**
     * Register a deleting model event with the dispatcher.
     *
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    public static function deleting($callback)
    {
    }
    /**
     * Register a deleted model event with the dispatcher.
     *
     * @param  \Illuminate\Events\QueuedClosure|(\Closure(static): mixed)|array|class-string  $callback
     * @return void
     */
    public static function deleted($callback)
    {
    }
}
