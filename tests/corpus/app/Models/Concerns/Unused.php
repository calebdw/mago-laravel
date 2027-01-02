<?php

declare(strict_types=1);

namespace App\Models\Concerns;

trait Unused
{
    public function unused(): void
    {
        // @mago-expect analysis:non-existent-method
        $this->getKey();
    }
}
