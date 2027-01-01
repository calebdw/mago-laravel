<?php

namespace Illuminate\Database\Eloquent\Concerns;

/** */
trait HasRelationships
{
    /**
     * Get the relationships that are touched on save.
     *
     * @return list<string>
     */
    public function getTouchedRelations()
    {
    }
    /**
     * Define a dynamic relation resolver.
     *
     * @param  string  $name
     * @param  (\Closure(static): mixed)  $callback
     * @return void
     */
    public static function resolveRelationUsing($name, \Closure $callback)
    {
    }
}
