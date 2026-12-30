<?php

namespace Illuminate\Foundation\Testing\Concerns;

trait InteractsWithViews
{
    /**
     * Create a new TestView from the given view.
     *
     * @param  string  $view
     * @param  \Illuminate\Contracts\Support\Arrayable<*, *>|array<string, mixed>  $data
     * @return \Illuminate\Testing\TestView
     */
    protected function view(string $view, $data = [])
    {
    }
}
