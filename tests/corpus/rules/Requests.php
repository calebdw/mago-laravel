<?php

declare(strict_types=1);

namespace Corpus\Rules;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class ProfileController
{
    public function show(Request $request, Guard $guard): ?Authenticatable
    {
        $request->user();
        Auth::guard('web')->user();
        auth('web')->user();
        $guard->user();
        Auth::id();

        // @mago-expect analysis:laravel/eloquent/laravel-auth-in-request-scope
        if (Auth::check()) {
            return null;
        }

        // @mago-expect analysis:laravel/eloquent/laravel-auth-in-request-scope
        if (!auth()->guest()) {
            return null;
        }

        // @mago-expect analysis:laravel/eloquent/laravel-auth-in-request-scope
        return \auth()->user();
    }

    public function edit(ProfileRequest $request): Closure
    {
        // @mago-expect analysis:laravel/eloquent/laravel-auth-in-request-scope
        $arrow = static fn(): ?Authenticatable => Auth::user();
        $closure = static function () use ($request): ?Authenticatable {
            $request->all();

            // @mago-expect analysis:laravel/eloquent/laravel-auth-in-request-scope
            return Auth::user();
        };
        $other = static fn(string $request): ?Authenticatable => $request === '' ? null : Auth::user();
        $arrow();
        $other('');
        $closure();

        return static function (): ?Authenticatable {
            return Auth::user();
        };
    }

    public function index(?Request $request = null): ?Authenticatable
    {
        return $request === null ? null : Auth::user();
    }

    public function update(Request $request): ?Authenticatable
    {
        $request = Request::create('/' . $request->path());

        return $request->isSecure() ? null : Auth::user();
    }

    public function none(): bool
    {
        return Auth::check();
    }
}

class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        // @mago-expect analysis:laravel/eloquent/laravel-auth-in-request-scope
        return Auth::check();
    }

    public static function isOpen(): bool
    {
        return Auth::guest();
    }
}

final class CustomRequest extends FormRequest
{
    public function user(mixed $guard = null): ?Authenticatable
    {
        return $guard === null ? Auth::user() : null;
    }
}
