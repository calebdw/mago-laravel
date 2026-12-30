<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BuiltRequest extends FormRequest
{
    /** @return array<array-key, mixed> */
    public function rules(): array
    {
        $rules = ['title' => 'required|string'];

        return $rules;
    }
}
