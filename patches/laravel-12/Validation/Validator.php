<?php

namespace Illuminate\Validation;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
/**
 * @template TValidated of array = array<string, mixed>
 * 
 */
class Validator implements \Illuminate\Contracts\Validation\Validator
{
    /**
     * @param  string  $errorBag
     * @return TValidated
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function validateWithBag($errorBag)
    {
    }
    /**
     * @param  array<string>|null  $keys
     *
     * @return ($keys is null ? \Illuminate\Support\ValidatedInput<TValidated> : array<string, mixed>)
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function safe(?array $keys = null)
    {
    }
}
class ValidationException extends \Exception
{
}
