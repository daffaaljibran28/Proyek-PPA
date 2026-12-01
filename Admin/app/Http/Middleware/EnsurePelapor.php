<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePelapor
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()) {
            return redirect()->guest(route('pelapor.login'));
        }

        if (strtolower((string) $request->user()->role) !== 'pengguna') {
            abort(403);
        }

        if (! $request->user()->is_active) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('pelapor.login')
                ->withErrors(['email' => 'Akun Anda telah dinonaktifkan. Hubungi administrator.']);
        }

        if ($request->user()->email_verified_at === null) {
            $email = $request->user()->email;
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('pelapor.email-verification', ['email' => $email])
                ->with('status', 'Verifikasi email Anda terlebih dahulu untuk melanjutkan.');
        }

        return $next($request);
    }
}