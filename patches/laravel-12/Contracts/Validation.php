<?php

namespace Illuminate\Contracts\Validation;

/**
 * @template TValidated of array = array<string, mixed>
 */
interface Validator extends \Illuminate\Contracts\Support\MessageProvider
{
    /**
     * @return TValidated
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function validate();
    /**
     * @return TValidated
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function validated();
}
