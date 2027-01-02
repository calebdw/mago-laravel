<?php

declare(strict_types=1);

namespace Corpus\Rules;

use Illuminate\Contracts\Translation\Translator as TranslatorContract;
use Illuminate\Support\Facades\Lang;
use Illuminate\Translation\Translator;

function translations(Translator $translator, TranslatorContract $contract, bool $flag, string $name): void
{
    __('messages');
    __('messages.welcome');
    trans('messages.nested');
    trans_choice('messages.nested.key', 1);
    __('messages.nested.empty');
    __('auth.failed');
    Lang::get('sub/lines.greeting');
    Lang::get('messages.solo');
    Lang::get('site.title');
    __('shop::messages.welcome');
    __('unknown::messages.welcome');
    __('messages.' . $name);
    __();

    // These can be their own translation.
    __('Save changes');
    __('Please wait...');
    __('Welcome. Nice to see you.');
    __('Save');

    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    __('messages.welcom');
    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    __('mesages.welcome');
    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    __('messages.later');
    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    __('shop::messages.welcom');
    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    \trans('messages.nested.kye');
    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    trans_choice(number: 1, key: 'messages.apples');
    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    trans()->get('messages.welcom');
    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    Lang::get(key: 'sub/lines.farewell');
    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    Lang::choice('messages.apples', 1);
    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    $translator->get($flag ? 'messages.welcome' : 'messages.goodbye');
    // @mago-expect analysis:laravel/eloquent/laravel-missing-translation
    $contract->choice('messages.apples', 1);
}
