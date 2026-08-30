<?php

declare(strict_types=1);

namespace Illuminate\Database\Eloquent;

abstract class Model
{
    public function __get(string $key): mixed
    {
        return null;
    }

    public function __set(string $key, mixed $value): void {}
}
