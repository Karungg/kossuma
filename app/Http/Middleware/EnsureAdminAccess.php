<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAccess
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $stealth = (bool) config('admin.stealth_404', true);
        $user = $request->user();

        if (! $user instanceof User) {
            if ($stealth) {
                abort(404);
            }

            return redirect()->guest(route('login'));
        }

        if (! $user->hasRole('Admin')) {
            abort($stealth ? 404 : 403);
        }

        if ((bool) config('admin.require_two_factor', false)) {
            $hasTwoFactor = $user->two_factor_confirmed_at !== null;
            $hasPasskey = $user->passkeys()->exists();

            if (! $hasTwoFactor && ! $hasPasskey) {
                if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                    return response()->json([
                        'message' => 'Aktifkan 2FA atau Passkey terlebih dahulu untuk mengakses panel admin.',
                    ], 403);
                }

                return redirect()
                    ->route('security.edit')
                    ->with('status', 'Aktifkan 2FA atau Passkey terlebih dahulu untuk mengakses panel admin.');
            }
        }

        return $next($request);
    }
}
