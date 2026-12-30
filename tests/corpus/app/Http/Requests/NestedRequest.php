<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NestedRequest extends FormRequest
{
    /** @return array<array-key, mixed> */
    public function rules(): array
    {
        return [
            'tasks' => 'array',
            'tasks.*.name' => 'required|string',
            'info' => 'required|array',
            'info.status' => 'nullable|string',
            'a.b' => 'required|array',
            'a.b.c' => 'string',
            'settings' => ['required', Rule::array()],
            'settings.theme' => 'string',
            'title' => 'exclude_if:draft,1|required|string',
            'ids' => 'required|list',
            'ids.*' => 'required|integer',
            'meta' => 'required|array:a,b',
            'meta.a' => 'string',
            'text' => 'required|string',
            'text.*' => 'integer',
            'gone' => 'missing',
        ];
    }
}
