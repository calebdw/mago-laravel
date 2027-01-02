<?php

declare(strict_types=1);

namespace Corpus;

use App\Models\User;
use App\Models\Post;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

enum Suit: string
{
    case Hearts = 'h';
    case Clubs = 'c';

    public function isRed(): bool
    {
        return $this === self::Hearts;
    }
}

function http_and_dates(Factory $http, CarbonImmutable $from): void
{
    \Mago\confirm(Http::get('x'), 'Illuminate\Http\Client\Response');
    \Mago\confirm(Http::withToken('x'), 'Illuminate\Http\Client\PendingRequest<false>');
    \Mago\confirm(Http::withToken('x')->get('x'), 'Illuminate\Http\Client\Response');
    \Mago\confirm($http->baseUrl('x')->get('x'), 'Illuminate\Http\Client\Response');
    \Mago\confirm($http->get('x'), 'Illuminate\Http\Client\Response');
    \Mago\confirm(Http::async()->get('x'), 'Illuminate\Http\Client\Promises\LazyPromise');
    foreach ($from->weeksUntil($from) as $week) {
        \Mago\confirm($week, 'Carbon\CarbonInterface');
    }
    \Mago\confirm(collect($from->toPeriod($from)), 'Illuminate\Support\Collection<int, Carbon\CarbonInterface>');
    \Mago\confirm(collect(Suit::cases())->filter->isRed(), 'Illuminate\Support\Collection<int, enum(Corpus\Suit)>');
    \Mago\confirm(collect(Suit::cases())->map->value, 'Illuminate\Support\Collection<int, string>');
    \Mago\confirm(User::all()->filter->exists, 'Illuminate\Database\Eloquent\Collection<int, App\Models\User>');
}

function responses(?string $content, ?string $view): void
{
    \Mago\confirm(response($content), 'Illuminate\Http\Response');
    \Mago\confirm(response(), 'Illuminate\Contracts\Routing\ResponseFactory');
    \Mago\confirm(view($view), 'Illuminate\View\View');
    \Mago\confirm(view(), 'Illuminate\Contracts\View\Factory');
}

function customDates(Request $request, Post $post, ScheduledEvent $event): void
{
    \Mago\confirm(now(), 'Carbon\CarbonImmutable');
    \Mago\confirm(today()->addDay(), 'Carbon\CarbonImmutable');
    \Mago\confirm(Date::parse('today'), 'Carbon\CarbonImmutable');
    \Mago\confirm(Date::createFromFormat('Y', '2026'), 'Carbon\CarbonImmutable|null');
    \Mago\confirm($request->date('starts_at'), 'Carbon\CarbonImmutable|null');
    \Mago\confirm($post->freshTimestamp(), 'Carbon\CarbonImmutable');
    \Mago\confirm($event->nextRunDate(), 'Carbon\CarbonImmutable');
    \Mago\confirm(str('today')->toDate(), 'Carbon\CarbonImmutable');
}
