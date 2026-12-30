<?php

declare(strict_types=1);

namespace App\Http;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Invoice */
final class InvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        \Mago\confirm($this->total, 'int');
        \Mago\confirm($this->ownerLabel, 'string');

        // @mago-expect analysis:non-documented-property
        \Mago\confirm($this->resource, 'App\Models\Invoice');
        $this->resource->load('owner');
        \Mago\confirm($this->resource->owner, 'App\Models\User|null');

        return ['total' => $this->total, 'typo' => $this->totl];
    }
}
