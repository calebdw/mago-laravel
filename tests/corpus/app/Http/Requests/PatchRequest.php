<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PatchRequest extends FormRequest
{
    /** @return array<array-key, mixed> */
    public function rules(): array
    {
        if ($this->isMethod('PATCH')) {
            return ['note' => 'string'];
        }

        return [
            'title' => 'required|string',
            'note' => 'string',
        ];
    }
}
