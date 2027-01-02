<?php

declare(strict_types=1);

namespace App\Models;

use App\Http\InvoiceResource;
use App\Models\Concerns\HasOwner;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UseResource;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UseEloquentBuilder(InvoiceBuilder::class)]
#[UseFactory(InvoiceFactory::class)]
#[UseResource(InvoiceResource::class)]
final class Invoice extends Model
{
    // @mago-expect analysis:missing-template-parameter
    use HasFactory;
    use HasOwner;
    use SoftDeletes;
}
