<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\EmployeeMenu;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class SessionController
{
    public function login(LoginRequest $request)
    {
        $request->ensureIsNotRateLimited();
        if (!Auth::guard('web')->once($request->only('name', 'password'))) {
            RateLimiter::hit($request->throttleKey());
            throw ValidationException::withMessages(['name' => 'Nama pengguna atau kata sandi salah.']);
        }
        $user = Auth::guard('web')->user();
        abort_unless($user instanceof User, 403, 'Akun tidak dapat digunakan.');
        abort_if((int) $user->status_id === 6, 403, 'Akun belum aktif. Hubungi admin.');
        abort_unless(EmployeeMenu::eligible($user), 403,
            'Peran akun ini belum didukung aplikasi karyawan. Gunakan dashboard web Kinerja.');
        RateLimiter::clear($request->throttleKey());
        return response()->json([
            'token' => $user->createToken('absensi2android', ['employee'], now()->addDays(30))->plainTextToken,
            'user_id' => $user->id,
            'server_time' => now()->toIso8601String(),
        ])
            ->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Sesi berakhir.']);
    }
}
