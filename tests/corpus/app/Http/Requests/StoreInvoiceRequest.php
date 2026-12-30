<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Status;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class StoreInvoiceRequest extends FormRequest
{
    public const TITLE = 'title';

    /** @return array<array-key, mixed> */
    public function rules(): array
    {
        return [
            self::TITLE => ['required', 'string'],
            'body' => 'nullable|string',
            'pages' => 'integer',
            'copies' => 'required|integer|min:1|max:10',
            'status' => ['required', Rule::enum(Status::class)],
            'color' => 'in:red,blue',
            'size' => ['required', Rule::in(['s', 'm'])],
            'paid' => 'required|boolean:strict',
            'terms' => 'accepted',
            'tags' => 'array',
            'tags.*' => 'string',
            'author.name' => 'required|string',
            'scan' => ['required', File::types(['pdf'])->max('25mb')],
            'note' => [Rule::required(), Rule::string()->max(10)],
            'kind' => [$this->boolean('new') ? 'required' : 'nullable', 'string'],
            'draft' => [Rule::when($this->boolean('new'), 'required', 'nullable'), 'string'],
        ];
    }
}
