<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $input = $credentials['username'];
        $field = filter_var($input, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $attempt = Auth::attempt(
            [$field => $input, 'password' => $credentials['password']],
            $request->boolean('remember')
        );

        if ($attempt) {
            $request->session()->regenerate();

            $user   = Auth::user();
            $actor  = $user->username ?? $user->email ?? 'unknown';
            $role   = $user->role ?? 'unknown';

            // Audit log — wrap in try/catch so a DB error never blocks login
            try {
                AuditLog::record(
                    'access_control',
                    $actor,
                    'login',
                    $actor,
                    "User [{$actor}] role [{$role}] logged in"
                );
            } catch (\Throwable) {
                // non-critical — continue login
            }

            return redirect()->intended(route('home'));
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

        // Audit BEFORE invalidating session, wrapped so it never blocks logout
        if ($user) {
            try {
                AuditLog::record(
                    'access_control',
                    $actor,
                    'logout',
                    $actor,
                    "User [{$actor}] logged out"
                );
            } catch (\Throwable) {
                // non-critical — continue logout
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
            'new_password'     => 'required|string|min:6|confirmed',
        ], [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'new_password.required'     => 'Password baru wajib diisi.',
            'new_password.min'          => 'Password baru minimal 6 karakter.',
            'new_password.confirmed'    => 'Konfirmasi password baru tidak cocok.',
        ]);

        /** @var User $user */
        $user = Auth::user();

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Password saat ini tidak sesuai.']);
        }

        $user->password = $request->new_password;
        $user->save();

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
     * Ganti password user mana saja (khusus MasterAdmin).
     */
    public function adminUpdatePassword(Request $request, int $id)
    {
        if (!Auth::user()?->isMasterAdmin()) {
            abort(403, 'Hanya Master Admin yang dapat mengubah password akun pengguna lain.');
        }

        $request->validate([
            'new_password' => 'required|string|min:6|confirmed',
        ], [
            'new_password.required'  => 'Password baru wajib diisi.',
            'new_password.min'       => 'Password baru minimal 6 karakter.',
            'new_password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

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
