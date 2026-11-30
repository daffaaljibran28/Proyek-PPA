<?php

namespace App\Services;

use App\Mail\VerificationOtpMail;
use App\Models\EmailVerificationOtp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class EmailVerificationOtpService
{
    public function sendForLogin(User $user): bool
    {
        return RateLimiter::attempt(
            'email-verification-login:'.$user->id,
            1,
            function () use ($user): bool {
                $this->send($user);

                return true;
            },
            60
        );
    }

    public function send(User $user): void
    {
        $otp = (string) random_int(100000, 999999);

        DB::transaction(function () use ($user, $otp): void {
            EmailVerificationOtp::where('email', $user->email)->delete();
            EmailVerificationOtp::create([
                'email' => $user->email,
                'otp' => Hash::make($otp),
                'expires_at' => now()->addMinutes(10),
            ]);
        });

        Mail::to($user->email)->send(new VerificationOtpMail($otp));
    }

    public function verify(string $email, string $code): bool
    {
        return DB::transaction(function () use ($email, $code): bool {
            $user = User::where('email', $email)
                ->where('role', 'pengguna')
                ->lockForUpdate()
                ->first();

            if (! $user || $user->email_verified_at !== null) {
                return false;
            }

            $otp = EmailVerificationOtp::where('email', $email)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if (! $otp || ! $otp->expires_at->isFuture() || ! Hash::check($code, $otp->otp)) {
                return false;
            }

            $user->forceFill(['email_verified_at' => now()])->save();
            $otp->delete();

            return true;
        });
    }
}
