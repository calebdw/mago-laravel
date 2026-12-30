<?php

namespace Illuminate\Notifications\Messages;

class MailMessage extends \Illuminate\Notifications\Messages\SimpleMessage implements \Illuminate\Contracts\Support\Renderable
{
    /**
     * @param  string  $view
     * @param  array<string, mixed>  $data
     * @return $this
     */
    public function markdown($view, array $data = [])
    {
    }
    /**
     * @param  string[]|string  $view
     * @param  array<string, mixed>  $data
     * @return $this
     */
    public function view($view, array $data = [])
    {
    }
    /**
     * @param  string  $textView
     * @param  array<string, mixed>  $data
     * @return $this
     */
    public function text($textView, array $data = [])
    {
    }
}
