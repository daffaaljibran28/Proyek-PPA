<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmailVerificationOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class PelaporAuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check() && strtolower((string) Auth::user()->role) === 'pengguna') {
            return redirect()->route('pelapor.home');
        }

        return view('pelapor.auth.login');
    }

    public function login(Request $request, EmailVerificationOtpService $otpService)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string'], 
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Email atau Nomor HP wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $field = filter_var($credentials['email'], FILTER_VALIDATE_EMAIL) ? 'email' : 'no_hp';
        $user = User::where($field, $credentials['email'])
            ->where('role', 'pengguna')
            ->where('is_active', true)
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return back()->withInput($request->only('email', 'remember'))->withErrors([
                'email' => 'Email/Nomor HP atau kata sandi tidak sesuai dengan akun pelapor.',
            ]);
        }

        if ($user->email_verified_at === null) {
            $otpSent = $otpService->sendForLogin($user);

            return redirect()->route('pelapor.email-verification', ['email' => $user->email])
                ->with(
                    'status',
                    $otpSent
                        ? 'Kode OTP verifikasi telah dikirim ke email Anda.'
                        : 'Kode OTP baru saja dikirim. Periksa inbox atau folder spam email Anda.'
                );
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('pelapor.home'));
    }

    public function showRegister()
    {
        return view('pelapor.auth.register');
    }

    public function register(Request $request, EmailVerificationOtpService $otpService)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^[\p{L}\p{M} ]+$/u'],
            'nik' => ['required', 'digits:16', 'unique:user,nik'],
            'tanggal_lahir' => ['required', 'date_format:Y-m-d'],
            'alamat' => ['required', 'string', 'max:2000'],
            'email' => ['required', 'email', 'max:255', 'unique:user,email'],
            'no_hp' => ['required', 'regex:/^08[0-9]{8,11}$/', 'unique:user,no_hp'],
            'password' => ['required', 'string', 'min:8', 'regex:/^(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9])(?=.*[!@#$%^&*]).+$/', 'confirmed'],
        ], [
            'name.regex' => 'Nama lengkap hanya boleh berisi huruf dan spasi.',
            'nik.digits' => 'NIK harus terdiri dari 16 digit angka.',
            'nik.unique' => 'NIK ini sudah terdaftar.',
            'tanggal_lahir.date_format' => 'Tanggal lahir tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar.',
            'no_hp.regex' => 'Nomor HP harus diawali 08 dan berisi 10 sampai 13 digit.',
            'no_hp.unique' => 'Nomor HP ini sudah terdaftar.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.regex' => 'Kata sandi harus memiliki huruf besar, huruf kecil, angka, dan simbol (!@#$%^&*).',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'nik' => $validated['nik'],
            'tanggal_lahir' => $validated['tanggal_lahir'],
            'alamat' => $validated['alamat'],
            'email' => $validated['email'],
            'no_hp' => $validated['no_hp'],
            'role' => 'pengguna',
            'password' => Hash::make($validated['password']),
            'email_verified_at' => null,
        ]);

        $otpService->send($user);

        return redirect()->route('pelapor.email-verification', ['email' => $user->email])
            ->with('status', 'Kode OTP verifikasi telah dikirim ke email Anda.');
    }

    public function showEmailVerification(Request $request)
    {
        return view('pelapor.auth.verify-email', [
            'email' => (string) $request->query('email', old('email', '')),
        ]);
    }

    public function verifyEmail(Request $request, EmailVerificationOtpService $otpService)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'otp' => ['required', 'digits:6'],
        ], [
            'otp.digits' => 'Kode OTP harus terdiri dari 6 digit angka.',
        ]);

        $user = User::where('email', $validated['email'])
            ->where('role', 'pengguna')
            ->first();

        if ($user?->email_verified_at !== null) {
            return redirect()->route('pelapor.login')
                ->with('success', 'Email Anda sudah diverifikasi. Silakan masuk.');
        }

        if (! $otpService->verify($validated['email'], $validated['otp'])) {
            return back()->withInput()->withErrors([
                'otp' => 'Kode OTP salah atau sudah kedaluwarsa.',
            ]);
        }

        return redirect()->route('pelapor.login')
            ->with('success', 'Email berhasil diverifikasi. Silakan masuk ke akun Anda.');
    }

    public function resendEmailVerification(Request $request, EmailVerificationOtpService $otpService)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);
        $user = User::where('email', $validated['email'])
            ->where('role', 'pengguna')
            ->whereNull('email_verified_at')
            ->first();

        if (! $user) {
            return back()->withInput()->withErrors([
                'email' => 'Akun belum diverifikasi tidak ditemukan.',
            ]);
        }

        $otpService->send($user);

        return redirect()->route('pelapor.email-verification', ['email' => $user->email])
            ->with('status', 'Kode OTP baru telah dikirim ke email Anda.');
    }

    /**
     * Menampilkan halaman form atur ulang sandi.
     */
    public function showLinkRequestForm()
    {
        return view('pelapor.auth.forgot-password');
    }

    /**
     * Memproses keluar (logout) pelapor.
     */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('pelapor.login')->with('success', 'Anda telah keluar dari akun.');
    }
}