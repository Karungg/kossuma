<?php

namespace App\Http\Responses;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract, TwoFactorLoginResponseContract
{
    public function toResponse($request): Response
    {
        $name = $request->user()?->name;
        $message = is_string($name) && $name !== ''
            ? "Selamat datang kembali, {$name}!"
            : 'Selamat datang kembali!';

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return redirect()->intended($this->redirectPath($request));
    }

    protected function redirectPath(Request $request): string
    {
        if ($request->user()?->hasRole('Admin')) {
            return route('admin.dashboard', absolute: false);
        }

        return route('home', absolute: false);
    }
}
