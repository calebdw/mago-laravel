<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

function traits(Invoice $invoice): void
{
    \Mago\confirm($invoice->owner, 'App\Models\User|null');
    \Mago\confirm($invoice->ownerLabel, 'string');
}

function builders(mixed $id): void
{
    \Mago\confirm(Invoice::query()->withTrashed()->paid(), 'App\Models\InvoiceBuilder');
    \Mago\confirm(Invoice::find($id), 'App\Models\Invoice|null');
    \Mago\confirm(Invoice::findOrFail($id), 'App\Models\Invoice');
}

function factories(): void
{
    \Mago\confirm(Invoice::factory()->paid(), 'Database\Factories\InvoiceFactory');
    \Mago\confirm(Invoice::factory()->forOwner()->trashed()->paid(), 'Database\Factories\InvoiceFactory');
    \Mago\confirm(Invoice::factory()->createOne(), 'App\Models\Invoice');
    \Mago\confirm(Invoice::factory()->paid()->create(), 'App\Models\Invoice');
    \Mago\confirm(Invoice::factory(2)->paid()->create(), 'Illuminate\Database\Eloquent\Collection<int, App\Models\Invoice>');
    \Mago\confirm(Invoice::factory()->count(2)->make(), 'Illuminate\Database\Eloquent\Collection<int, App\Models\Invoice>');
    \Mago\confirm(Invoice::factory(2)->count(null)->create(), 'App\Models\Invoice');
}

function relationClosures(): void
{
    User::query()->whereHas('invoices', static function ($query): void {
        \Mago\confirm($query, 'App\Models\InvoiceBuilder');
    });
    User::whereHas('invoices', static function ($query): void {
        \Mago\confirm($query, 'App\Models\InvoiceBuilder');
    });
    User::whereHas('invoices.owner', static function ($query): void {
        \Mago\confirm($query, 'Illuminate\Database\Eloquent\Builder<App\Models\User>');
    });
    User::query()->whereRelation('invoices', 'paid', true);
}

function authentication(Request $request): void
{
    \Mago\confirm(auth()->user(), 'App\Models\User|null');
    \Mago\confirm(Auth::user(), 'App\Models\User|null');
    \Mago\confirm($request->user(), 'App\Models\User|null');
    \Mago\confirm(auth('web'), 'Illuminate\Auth\SessionGuard');
    \Mago\confirm(auth()->id(), 'int|null|string');
    \Mago\confirm($request->anything, 'mixed');
}

function dates(Carbon $date): void
{
    \Mago\confirm($date->toShopDate(), 'string');
}
