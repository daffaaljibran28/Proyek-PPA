<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmailVerificationOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request, EmailVerificationOtpService $otpService)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'nik' => 'required|string|size:16|unique:user,nik',
            'no_hp' => 'required|string|min:10|max:20|unique:user,no_hp',
            'email' => 'required|string|email|max:255|unique:user,email',
            'password' => 'required|string|min:8',
            'tanggal_lahir' => 'nullable|string|max:50',
            'alamat' => 'nullable|string|max:2000',
        ], [
            'nik.unique' => 'NIK ini sudah terdaftar.',
            'email.unique' => 'Email ini sudah terdaftar.',
            'no_hp.unique' => 'Nomor HP ini sudah terdaftar.',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'nik' => $validated['nik'],
            'tanggal_lahir' => $validated['tanggal_lahir'] ?? null,
            'alamat' => $validated['alamat'] ?? null,
            'email' => $validated['email'],
            'no_hp' => $validated['no_hp'],
            'role' => 'pengguna',
            'password' => Hash::make($validated['password']),
            'email_verified_at' => null,
        ]);

        $otpService->send($user);

        return response()->json([
            'status' => 'success',
            'message' => 'Registrasi berhasil. Kode OTP verifikasi telah dikirim ke email Anda.',
            'data' => ['email' => $user->email],
        ], 201);
    }

    public function login(Request $request, EmailVerificationOtpService $otpService)
    {
        $request->validate([
            'email' => 'required|string|max:255',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)
            ->orWhere('no_hp', $request->email)
            ->first();

        if (
            ! $user
            || strtolower((string) $user->role) !== 'pengguna'
            || ! $user->is_active
            || ! Hash::check($request->password, $user->password)
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Email atau password salah!',
            ], 401);
        }

        if ($user->email_verified_at === null) {
            $otpSent = $otpService->sendForLogin($user);

            return response()->json([
                'status' => 'error',
                'code' => 'EMAIL_NOT_VERIFIED',
                'message' => 'Email belum diverifikasi. Masukkan kode OTP untuk melanjutkan.',
                'data' => [
                    'email' => $user->email,
                    'otp_sent' => $otpSent,
                ],
            ], 403);
        }

        $user->tokens()->where('name', 'flutter-app')->delete();
        $token = $user->createToken('flutter-app')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Login berhasil',
            'data' => [...$user->makeHidden('no_id_card')->toArray(), 'token' => $token],
        ], 200);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Berhasil keluar.',
        ]);
    }
}
