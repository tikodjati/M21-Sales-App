<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminWeb
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (!$user) {
            return redirect()
                ->route('admin.login')
                ->with('error', 'Silakan masuk menggunakan akun Admin terlebih dahulu.');
        }

        if (!$user->isAdmin() || $user->status !== 'active') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('admin.login')
                ->with('error', 'Halaman ini khusus untuk akun Admin yang aktif.');
        }

        return $next($request);
    }
}
