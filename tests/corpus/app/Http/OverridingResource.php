<?php

declare(strict_types=1);

namespace App\Http;

use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;

final class OverridingResource extends JsonResource
{
    /** @var User */
    public $resource;

    public function email(): ?string
    {
        \Mago\confirm($this->resource->email, 'null|string');

        return $this->resource->email;
    }
}
