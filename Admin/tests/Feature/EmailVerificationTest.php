<?php

namespace Tests\Feature;

use App\Mail\VerificationOtpMail;
use App\Models\EmailVerificationOtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_email_uses_the_branded_otp_layout(): void
    {
        $html = (new VerificationOtpMail('123456'))->render();

        $this->assertStringContainsString('SAPA PPA', $html);
        $this->assertStringContainsString('Verifikasi email Anda', $html);
        $this->assertStringContainsString('123456', $html);
        $this->assertStringContainsString('Peringatan keamanan', $html);
    }

    public function test_resend_replaces_the_hashed_otp_and_expired_codes_cannot_verify(): void
    {
        Mail::fake();
        $user = User::create([
            'name' => 'Pengguna OTP',
            'email' => 'otp@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'pengguna',
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/email-verification/resend-otp', ['email' => $user->email])
            ->assertOk();
        $this->postJson('/api/email-verification/resend-otp', ['email' => $user->email])
            ->assertOk();
        $secondOtp = null;
        Mail::assertSent(VerificationOtpMail::class, function (VerificationOtpMail $mail) use (&$secondOtp): bool {
            $secondOtp = $mail->otp;

            return true;
        });

        $this->assertSame(1, EmailVerificationOtp::where('email', $user->email)->count());
        $storedOtp = EmailVerificationOtp::where('email', $user->email)->firstOrFail();
        $this->assertTrue(Hash::check($secondOtp, $storedOtp->otp));

        $this->postJson('/api/email-verification/verify-otp', [
            'email' => $user->email,
            'otp' => $secondOtp,
        ])->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('email_verification_otps', ['email' => $user->email]);
    }

    public function test_expired_and_incorrect_otps_do_not_verify_an_account(): void
    {
        $user = User::create([
            'name' => 'Pengguna OTP',
            'email' => 'expired@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'pengguna',
        ]);
        EmailVerificationOtp::create([
            'email' => $user->email,
            'otp' => Hash::make('123456'),
            'expires_at' => now()->subSecond(),
        ]);

        $this->postJson('/api/email-verification/verify-otp', [
            'email' => $user->email,
            'otp' => '123456',
        ])->assertUnprocessable();
        $this->assertNull($user->fresh()->email_verified_at);

        $this->postJson('/api/email-verification/verify-otp', [
            'email' => $user->email,
            'otp' => '654321',
        ])->assertUnprocessable();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_unverified_users_cannot_use_an_existing_mobile_token(): void
    {
        $user = User::create([
            'name' => 'Pengguna Belum Verifikasi',
            'email' => 'blocked@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'pengguna',
        ]);
        $token = $user->createToken('flutter-app')->plainTextToken;

        $this->withToken($token)->getJson('/api/user')
            ->assertForbidden()
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');
    }

    public function test_mobile_login_sends_an_otp_to_an_unverified_account_and_limits_repeat_sends(): void
    {
        Mail::fake();
        $user = User::create([
            'name' => 'Pengguna Belum Verifikasi',
            'email' => 'login-otp@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'pengguna',
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'Password123!',
        ])->assertForbidden()
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED')
            ->assertJsonPath('data.otp_sent', true);

        $sentOtp = Mail::sent(VerificationOtpMail::class)->first()->otp;
        $storedOtp = EmailVerificationOtp::where('email', $user->email)->firstOrFail();
        $this->assertTrue(Hash::check($sentOtp, $storedOtp->otp));

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'Password123!',
        ])->assertForbidden()
            ->assertJsonPath('data.otp_sent', false);
        $this->assertCount(1, Mail::sent(VerificationOtpMail::class));
    }
}
