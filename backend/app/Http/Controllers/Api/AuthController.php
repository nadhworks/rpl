<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    // Register User Baru
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'nip' => 'required|string|unique:users',
            'unit_kerja' => 'required|string',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'nip' => $request->nip,
            'unit_kerja' => $request->unit_kerja,
            'roles' => ['user'], // Default role
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Registrasi berhasil',
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    // Login User
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau password salah.'],
            ]);
        }

        if (!$user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Akun Anda tidak aktif.'],
            ]);
        }

        // Hapus token lama (optional, agar single session)
        // $user->tokens()->delete();

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil',
            'user' => $user,
            'roles' => $user->roles,
            'permissions' => $this->getUserPermissions($user),
            'redirect_to' => $this->getRedirectPath($user),
            'token' => $token,
        ]);
    }

    // Helper: Tentukan redirect path berdasarkan role
    private function getRedirectPath($user)
    {
        if ($user->hasRole('admin_sistem')) {
            return '/admin/dashboard';
        } elseif ($user->hasRole('admin_layanan')) {
            return '/admin/dashboard';
        } elseif ($user->hasRole('teknisi')) {
            return '/teknisi-dashboard';
        } else {
            return '/dashboard'; // Default untuk pegawai biasa
        }
    }

    // Helper: Tentukan permissions/features yg tersedia
    private function getUserPermissions($user)
    {
        return [
            'can_create_zoom_meeting' => $user->isZoomAdministrator(),
            'can_manage_repairs' => $user->hasRole('teknisi') || $user->hasRole('admin_layanan'),
            'can_approve_repairs' => $user->hasRole('admin_layanan'),
            'can_manage_vendors' => $user->hasRole('admin_layanan'),
            'can_manage_users' => $user->hasRole('admin_sistem'),
            'can_view_reports' => $user->hasRole('admin_sistem') || $user->hasRole('admin_layanan'),
        ];
    }

    // Logout
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logout berhasil']);
    }

    // Cek User Login (Untuk refresh halaman di Frontend)
    public function me(Request $request)
    {
        return response()->json($request->user());
    }
}