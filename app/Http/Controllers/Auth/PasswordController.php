<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini tidak cocok dengan data akun Anda.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal harus 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $user = $request->user();
        $newHashedPassword = Hash::make($validated['password']);

        $user->forceFill([
            'password' => $newHashedPassword,
            'remember_token' => Str::random(60),
        ])->save();

        // Sinkronkan hash sesi agar Filament AuthenticateSession tidak menendang pengguna admin/guru.
        $request->session()->put([
            'password_hash_web' => $newHashedPassword,
            'password_hash_' . Auth::getDefaultDriver() => $newHashedPassword,
        ]);
        $request->session()->regenerate();

        return back()->with('password_status', 'Kata sandi Anda berhasil diperbarui.');
    }
}

