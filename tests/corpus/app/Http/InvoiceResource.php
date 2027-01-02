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

        \Mago\confirm($this->resource, 'App\Models\Invoice');
        $this->resource->load('owner');
        \Mago\confirm($this->resource->owner, 'App\Models\User|null');

        $this->whenLoaded('owner', static fn($owner) => \Mago\confirm($owner, 'App\Models\User'));
        $this->whenLoaded('owner', static function ($owner): void {
            \Mago\confirm($owner, 'App\Models\User');
        });
        $this->whenHas('total', static fn($total) => \Mago\confirm($total, 'int'));
        $this->whenCounted('owner', static fn($count) => \Mago\confirm($count, 'non-negative-int'));
        $this->whenExistsLoaded('owner', static fn($exists) => \Mago\confirm($exists, 'bool'));
        $this->whenLoaded('unknown', static fn($value) => \Mago\confirm($value, 'mixed'));
        $this->whenLoaded('owner', self::collection(...));
        $this->whenLoaded('owner');

        \Mago\confirm(parent::toArray($request), 'array<string, mixed>');
        \Mago\confirm($this->only(['id', 'total']), "array{'id': non-negative-int, 'total': int}");
        \Mago\confirm($this->resource->only('total', 'nope'), "array{'nope': mixed, 'total': int}");

        // @mago-expect analysis:non-documented-property
        return ['total' => $this->total, 'typo' => $this->totl];
    }
}
