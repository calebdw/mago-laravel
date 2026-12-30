<?php

namespace Illuminate\Support\Testing\Fakes;

interface Fake
{
}
class EventFake implements \Illuminate\Contracts\Events\Dispatcher, \Illuminate\Support\Testing\Fakes\Fake
{
}
