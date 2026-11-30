<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmailVerificationOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class EmailVerificationController extends Controller
{
    public function verifyOtp(Request $request, EmailVerificationOtpService $otpService): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
            'otp' => ['required', 'digits:6'],
        ]);

        if ($validator->fails()) {
            return $this->error('Email atau format OTP tidak valid.', 422, [
                'errors' => $validator->errors(),
            ]);
        }

        $validated = $validator->validated();
        $verified = $otpService->verify($validated['email'], $validated['otp']);

        if (! $verified) {
            return $this->error('Kode OTP salah atau sudah kedaluwarsa.', 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Email berhasil diverifikasi. Silakan masuk.',
            'data' => null,
        ]);
    }

    public function resendOtp(Request $request, EmailVerificationOtpService $otpService): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->error('Periksa kembali alamat email Anda.', 422, [
                'errors' => $validator->errors(),
            ]);
        }

        $user = User::where('email', $validator->validated()['email'])
            ->where('role', 'pengguna')
            ->first();

        if (! $user || $user->email_verified_at !== null) {
            return $this->error('Akun tidak ditemukan atau email sudah diverifikasi.', 404);
        }

        $otpService->send($user);

        return response()->json([
            'status' => 'success',
            'message' => 'Kode OTP verifikasi telah dikirim ulang.',
            'data' => null,
        ]);
    }

    private function error(string $message, int $statusCode, ?array $data = null): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $message,
            'data' => $data,
        ], $statusCode);
    }
}
