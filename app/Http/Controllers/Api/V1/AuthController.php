<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Support\ApiMapper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $customerRole = Role::where('name', 'customer')->firstOrFail();

        $user = User::create([
            'role_id' => $customerRole->id,
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => trim($validated['phone']),
            'password' => $validated['password'],
            'is_active' => true,
        ]);

        $token = $user->createToken('customer-web')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => ApiMapper::user($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'expected_role' => ['nullable', 'string', Rule::in(['customer', 'cashier', 'owner'])],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::with('role')->where('email', $email)->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Email atau kata sandi salah.',
            ], 401);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'Akun ini sedang dinonaktifkan. Hubungi pemilik outlet.',
            ], 403);
        }

        $actualRole = $user->role?->name;
        if (! empty($validated['expected_role']) && $actualRole !== $validated['expected_role']) {
            return response()->json([
                'message' => 'Akun Anda terdaftar sebagai ' . ($user->role?->label ?? $actualRole) . ', bukan peran yang dipilih.',
            ], 403);
        }

        $token = $user->createToken('web-' . ($actualRole ?? 'user'))->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => ApiMapper::user($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Tidak terautentikasi.'], 401);
        }

        return response()->json([
            'user' => ApiMapper::user($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();
        if ($token) {
            $token->delete();
        }

        return response()->json([
            'message' => 'Berhasil keluar.',
        ]);
    }
}
