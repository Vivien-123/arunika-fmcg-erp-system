<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use App\Models\AuditLog;
use App\Models\User;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => 'required|string|max:150',
            'password' => 'required|string|max:200',
        ]);

        $input = trim($credentials['username']);
        $throttleKey = Str::lower($input) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            try {
                AuditLog::record(
                    'access_control',
                    $input,
                    'login_throttled',
                    $input,
                    "Login diblokir sementara ({$seconds}s) untuk [{$input}] dari IP [{$request->ip()}]"
                );
            } catch (\Throwable $e) {
                Log::error('[AuditLog] Gagal mencatat login_throttled: ' . $e->getMessage());
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => "Terlalu banyak percobaan login gagal. Coba lagi dalam {$seconds} detik.",
                ], 429);
            }

            return back()
                ->withErrors(['username' => "Terlalu banyak percobaan login gagal. Coba lagi dalam {$seconds} detik."])
                ->onlyInput('username')
                ->setStatusCode(429);
        }

        $field = filter_var($input, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $attempt = Auth::attempt(
            [$field => $input, 'password' => $credentials['password']],
            $request->boolean('remember')
        );

        if ($attempt) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            $user   = Auth::user();
            $actor  = $user->username ?? $user->email ?? 'unknown';
            $role   = $user->role ?? 'unknown';

            // Audit log — wrap in try/catch with stderr fallback so DB error is never silently swallowed
            try {
                AuditLog::record(
                    'access_control',
                    $actor,
                    'login',
                    $actor,
                    "User [{$actor}] role [{$role}] logged in from IP [{$request->ip()}]"
                );
            } catch (\Throwable $e) {
                Log::error('[AuditLog] Gagal mencatat login: ' . $e->getMessage());
            }

            return redirect()->intended(route('home'));
        }

        RateLimiter::hit($throttleKey, 60);

        try {
            AuditLog::record(
                'access_control',
                $input,
                'login_failed',
                $input,
                "Percobaan login gagal untuk [{$input}] dari IP [{$request->ip()}]"
            );
        } catch (\Throwable $e) {
            Log::error('[AuditLog] Gagal mencatat login_failed: ' . $e->getMessage());
        }

        return back()
            ->withErrors(['username' => 'Username atau password salah.'])
            ->onlyInput('username');
    }

    public function logout(Request $request)
    {
        // Capture user info BEFORE logout
        $user  = Auth::user();
        $actor = $user ? ($user->username ?? $user->email ?? 'unknown') : 'unknown';

        // Audit BEFORE invalidating session, wrapped with stderr fallback
        if ($user) {
            try {
                AuditLog::record(
                    'access_control',
                    $actor,
                    'logout',
                    $actor,
                    "User [{$actor}] logged out"
                );
            } catch (\Throwable $e) {
                Log::error('[AuditLog] Gagal mencatat logout: ' . $e->getMessage());
            }
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Ganti password akun yang sedang login (berlaku untuk seluruh role, termasuk Owner).
     */
    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'new_password'     => ['required', 'string', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ], [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'new_password.required'     => 'Password baru wajib diisi.',
            'new_password.min'          => 'Password baru minimal 10 karakter dengan kombinasi huruf besar, huruf kecil, dan angka.',
            'new_password.confirmed'    => 'Konfirmasi password baru tidak cocok.',
        ]);

        /** @var User $user */
        $user = Auth::user();

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Password saat ini tidak sesuai.']);
        }

        $user->password = $request->new_password;
        $user->save();
        $request->session()->regenerateToken();

        $actor = $user->username ?? $user->email;
        AuditLog::record(
            'access_control',
            $actor,
            'password_changed',
            $actor,
            "User [{$actor}] mengganti password akunnya sendiri."
        );

        return back()->with('success', "Password akun {$actor} berhasil diperbarui.");
    }

    /**
     * Ganti password user mana saja (khusus MasterAdmin + verifikasi sandi admin).
     */
    public function adminUpdatePassword(Request $request, int $id)
    {
        if (!Auth::user()?->isMasterAdmin()) {
            abort(403, 'Hanya Master Admin yang dapat mengubah password akun pengguna lain.');
        }

        $request->validate([
            'current_admin_password' => 'required|string',
            'new_password'           => ['required', 'string', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ], [
            'current_admin_password.required' => 'Password MasterAdmin saat ini wajib diisi untuk verifikasi.',
            'new_password.required'           => 'Password baru wajib diisi.',
            'new_password.min'                => 'Password baru minimal 10 karakter dengan kombinasi huruf besar, huruf kecil, dan angka.',
            'new_password.confirmed'          => 'Konfirmasi password baru tidak cocok.',
        ]);

        if (!Hash::check($request->current_admin_password, Auth::user()->password)) {
            return back()->withErrors(['current_admin_password' => 'Password MasterAdmin saat ini tidak sesuai.']);
        }

        $target = User::findOrFail($id);
        $target->password = $request->new_password;
        $target->save();

        $actor = Auth::user()->username ?? Auth::user()->email;
        AuditLog::record(
            'access_control',
            $target->username ?? $target->email,
            'password_reset',
            $actor,
            "MasterAdmin [{$actor}] memperbarui password akun [{$target->username}]."
        );

        return back()->with('success', "Password untuk akun {$target->username} berhasil diperbarui.");
    }
}
