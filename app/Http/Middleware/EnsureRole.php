<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Autentikasi diperlukan.',
            ], 401);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'Akun Anda sedang dinonaktifkan.',
            ], 403);
        }

        $user->loadMissing('role');

        if (! $user->hasRole(...$roles)) {
            return response()->json([
                'message' => 'Akses ditolak. Peran akun tidak memiliki izin untuk fitur ini.',
            ], 403);
        }

        return $next($request);
    }
}
