<?php

namespace App\Http\Responses;

use Inertia\Inertia;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Symfony\Component\HttpFoundation\Response;

class RegisterResponse implements RegisterResponseContract
{
    public function toResponse($request): Response
    {
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Akun berhasil dibuat. Selamat berbelanja!',
        ]);

        return redirect()->route('home');
    }
}
