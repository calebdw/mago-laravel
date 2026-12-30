<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OpenRequest extends FormRequest
{
    /** @return array<array-key, mixed> */
    public function rules(): array
    {
        return [
            'title' => 'required|string',
            'section' => 'required|integer|exists:' . $this->table() . ',id',
            'limit' => "required|integer|max:{$this->input('max')}",
            'level' => ['required', 'in:a,' . $this->table()],
            'any' => 'required|' . $this->table(),
            ...$this->more(),
        ];
    }

    /** @return array<string, mixed> */
    private function more(): array
    {
        return [];
    }

    private function table(): string
    {
        return 'sections';
    }
}
