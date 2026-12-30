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
}
