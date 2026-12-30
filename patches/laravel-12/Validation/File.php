<?php

namespace Illuminate\Validation\Rules;

class File implements \Illuminate\Contracts\Validation\Rule, \Illuminate\Contracts\Validation\DataAwareRule, \Illuminate\Contracts\Validation\ValidatorAwareRule
{
    /**
     * @param  static|callable|null  $callback
     * @return ($callback is null ? static : void)
     *
     * @throws \InvalidArgumentException
     */
    public static function defaults($callback = null)
    {
    }
}
