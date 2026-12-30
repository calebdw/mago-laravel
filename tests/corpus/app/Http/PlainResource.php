<?php

declare(strict_types=1);

namespace App\Http;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property User $resource */
final class PlainResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        \Mago\confirm($this->resource, 'App\Models\User');
        \Mago\confirm((new InvoiceResource(null))->resource, 'App\Models\Invoice');
        \Mago\confirm((new JsonResource(null))->resource, 'mixed');

        return [];
    }
}
