<?php

declare(strict_types=1);

namespace App\Http\Requests;

class ChildRequest extends StoreCommentRequest
{
    /** @return array<array-key, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'extra' => 'required|string',
        ];
    }
}
