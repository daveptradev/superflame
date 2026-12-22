<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Auth\Events\Registered;
use Throwable;

class AuthController extends Controller
{

    // =========================
    // REGISTER
    // =========================
    public function register(Request $request)
    {

        $request->validate([
            'name' => 'required|min:3',
            'email' => 'required|email',
            'password' => 'required|min:6|confirmed'
        ]);

        // 🔥 CEK EMAIL SUDAH ADA
        $existingUser = User::where('email', $request->email)->first();

        if ($existingUser) {

            // kalau email SUDAH ADA tapi BELUM VERIFY
            if (!$existingUser->hasVerifiedEmail()) {

                // kirim ulang email verify
                if (!$this->sendVerification($existingUser)) {
                    return back()
                        ->withErrors(['email' => 'Email verifikasi gagal dikirim. Silakan coba daftar lagi beberapa saat lagi.'])
                        ->withInput($request->only('name', 'email'))
                        ->with('switchToRegister', true);
                }

                return back()
                    ->with('registerSuccess', true)
                    ->with('successMessage', 'Link verifikasi baru telah dikirim. Silakan cek email.');
            }

            // kalau email SUDAH VERIFIED
            return back()
                ->withErrors([
                    'email' => 'Email sudah terdaftar. Silakan login.'
                ])
                ->withInput($request->only('email'))
                ->with('switchToLogin', true);
        }

        // 🔥 CREATE USER
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => bcrypt($request->password)
        ]);

        $sent = $this->sendVerification($user, newlyRegistered: true);
        Auth::login($user);

        return redirect()->route('verification.notice')
            ->with('verificationFailed', !$sent);
    }

    public function resendVerification(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect('/');
        }

        return redirect()->route('verification.notice')
            ->with('verificationFailed', !$this->sendVerification($request->user()));
    }

    private function sendVerification(User $user, bool $newlyRegistered = false): bool
    {
        try {
            if ($newlyRegistered) {
                // Laravel sends the first verification email through this event.
                event(new Registered($user));
            } else {
                $user->sendEmailVerificationNotification();
            }

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    // =========================
    // LOGIN
    // =========================
    public function login(Request $request)
    {

        $request->validate([
            'email' => 'required|email',
            'password' => 'required'
        ]);

        // 🔥 CEK EMAIL ADA
        $user = User::where('email', $request->email)->first();

        if (!$user) {

            return back()
                ->with('switchToRegister', true)
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'Email tidak terdaftar. Silakan buat akun terlebih dahulu.'
                ]);
        }

        // 🔥 CEK PASSWORD
        if (!Auth::attempt($request->only('email', 'password'))) {

            return back()
                ->withErrors([
                    'password' => 'Password salah'
                ])
                ->withInput($request->only('email'))
                ->with('openAuth', true);
        }

        // 🔥 CEK EMAIL VERIFIED
        if (!Auth::user()->hasVerifiedEmail()) {

            Auth::logout();

            return back()
                ->withErrors([
                    'email' => 'Silakan verifikasi email terlebih dahulu.'
                ])
                ->withInput($request->only('email'))
                ->with('openAuth', true);
        }

        return redirect('/');
    }


    // =========================
    // LOGOUT
    // =========================
    public function logout(Request $request)
{
    // HAPUS CART DULU
    $request->session()->forget('cart');

    $request->session()->forget('direct_checkout');

    // LOGOUT
    Auth::logout();

    // INVALIDATE
    $request->session()->invalidate();

    $request->session()->regenerateToken();

    return redirect('/');
}
}