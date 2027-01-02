<?php

declare(strict_types=1);

namespace Laravel\Mcp;

/** Stands in for the one of `laravel/mcp`, which is not installed here. */
class Request
{
    /**
     * @param array<string, mixed> $rules
     *
     * @return array<string, mixed>
     */
    public function validate(array $rules): array
    {
        return $rules;
    }
}
