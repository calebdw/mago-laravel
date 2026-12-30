<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCommentRequest extends FormRequest
{
    /** @return array<array-key, mixed> */
    public function rules(): array
    {
        return [
            7 => 'boolean',
            'comment' => ['required', 'string', fn(string $attribute, mixed $value): null => null],
        ];
    }
}
