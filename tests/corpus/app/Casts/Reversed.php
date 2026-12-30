<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** @implements CastsAttributes<non-empty-string, string> */
final class Reversed implements CastsAttributes
{
    /**
     * @param array<string, mixed> $attributes
     *
     * @return non-empty-string
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): string
    {
        return 'reversed';
    }

    /**
     * @param string|null $value
     * @param array<string, mixed> $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return $value ?? '';
    }
}
