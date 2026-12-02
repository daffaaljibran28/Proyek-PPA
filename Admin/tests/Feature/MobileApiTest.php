<?php

namespace Tests\Feature;

use App\Models\Informasi;
use App\Models\Laporan;
use App\Models\User;
use App\Mail\VerificationOtpMail;
use App\Notifications\MobileReportNotification;
use App\Notifications\PenugasanAwalPetugasNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_and_login_issue_a_mobile_token(): void
    {
        Mail::fake();
        $registration = $this->postJson('/api/register', [
            'name' => 'Pelapor Uji',
            'nik' => '3201010101010001',
            'tanggal_lahir' => '01-01-2000',
            'alamat' => 'Bandung',
            'email' => 'pelapor@example.test',
            'no_hp' => '081234567890',
            'password' => 'password123',
        ]);
        $registration->assertCreated()
            ->assertJsonPath('data.email', 'pelapor@example.test');
        $this->assertDatabaseHas('user', [
            'email' => 'pelapor@example.test',
            'email_verified_at' => null,
        ]);
        Mail::assertSent(VerificationOtpMail::class);
        $otp = Mail::sent(VerificationOtpMail::class)->first()->otp;
        $storedOtp = \App\Models\EmailVerificationOtp::where('email', 'pelapor@example.test')->firstOrFail();
        $this->assertTrue(Hash::check($otp, $storedOtp->otp));
        $this->assertTrue($storedOtp->expires_at->isFuture());

        $this->postJson('/api/login', [
            'email' => '081234567890',
            'password' => 'password123',
        ])->assertForbidden()
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED')
            ->assertJsonPath('data.otp_sent', true);
        $otp = Mail::sent(VerificationOtpMail::class)->last()->otp;
        $storedOtp = \App\Models\EmailVerificationOtp::where('email', 'pelapor@example.test')->firstOrFail();
        $this->assertTrue(Hash::check($otp, $storedOtp->otp));

        $this->postJson('/api/email-verification/verify-otp', [
            'email' => 'pelapor@example.test',
            'otp' => $otp,
        ])->assertOk();
        $this->assertDatabaseMissing('email_verification_otps', [
            'email' => 'pelapor@example.test',
        ]);

        $this->postJson('/api/login', [
            'email' => '081234567890',
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'Pelapor Uji')
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_database_seeder_creates_the_configured_admin_account(): void
    {
        Config::set('admin.email', 'admin@example.test');
        Config::set('admin.password', 'a-secure-test-password');

        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@example.test')->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue(Hash::check('a-secure-test-password', $admin->password));

        $this->post('/login', [
            'email' => 'admin@example.test',
            'password' => 'a-secure-test-password',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_mobile_reports_are_authenticated_and_scoped_to_the_owner(): void
    {
        Storage::fake('local');
        $owner = $this->createUser('owner@example.test');
        $other = $this->createUser('other@example.test');
        $petugas = User::create([
            'name' => 'Petugas Privasi',
            'email' => 'privacy-petugas@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'petugas',
            'is_active' => true,
        ]);
        $token = $owner->createToken('flutter-app')->plainTextToken;

        $created = $this->withToken($token)->post('/api/lapor', [
            'kategori' => 'Kekerasan',
            'sebagai' => 'Korban',
            'lokasi_kejadian' => 'Bandung',
            'tanggal_kejadian' => '2026-11-01',
            'kronologi' => 'Laporan untuk pengujian.',
            'bukti_lampiran' => [UploadedFile::fake()->image('bukti.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $reportId = $created->json('data.id_laporan');
        $this->assertNotEmpty($created->json('data.bukti_lampiran'));
        Storage::disk('local')->assertExists($created->json('data.bukti_lampiran'));
        $this->assertDatabaseHas('laporan_bukti', [
            'id_laporan' => $reportId,
            'path' => $created->json('data.bukti_lampiran'),
        ]);
        $created->assertJsonCount(1, 'data.riwayat_status')
            ->assertJsonPath('data.riwayat_status.0.status', 'Menunggu Verifikasi')
            ->assertJsonPath('data.riwayat_status.0.oleh', 'Sistem');
        $this->assertDatabaseHas('laporan_riwayat_status', [
            'id_laporan' => $reportId,
            'status' => 'Menunggu Verifikasi',
            'dicatat_oleh' => 'Sistem',
        ]);
        $this->assertSame(
            1,
            Laporan::findOrFail($reportId)
                ->statusHistoryEntries()
                ->where('status', 'Menunggu Verifikasi')
                ->count()
        );
        $this->assertTrue($owner->laporans()->whereKey($reportId)->exists());

        Laporan::create([
            'id_pengguna' => $other->id,
            'kategori' => 'Lainnya',
            'status_penanganan' => 'Menunggu Verifikasi',
        ]);

        $reportList = $this->withToken($token)->getJson('/api/riwayat');
        $reportList
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_pengguna', $owner->id);
        $this->withToken($token)->getJson('/api/laporan-terakhir')
            ->assertOk()
            ->assertJsonPath('data.id_laporan', $reportId);

        $this->withToken($token)->getJson("/api/notifikasi/{$owner->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status_penanganan', 'Menunggu Verifikasi')
            ->assertJsonPath('data.0.pesan', 'Laporan Anda telah diterima dan menunggu verifikasi.');

        $report = Laporan::findOrFail($reportId);
        $report->fill([
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugas->id,
        ]);
        $report->riwayat_status = [[
            'status' => 'Sedang Diproses',
            'pesan' => 'Pesan historis yang tidak menjadi sumber notifikasi.',
            'pada' => now()->toIso8601String(),
            'oleh' => 'Petugas',
            'catatan_internal' => 'Field internal pada riwayat.',
            'assigned_petugas_id' => $petugas->id,
        ]];
        $report->save();
        $notificationResponse = $this->withToken($token)->getJson("/api/notifikasi/{$owner->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pesan', 'Petugas sedang meninjau laporan Anda.');
        $reportList = $this->withToken($token)->getJson('/api/riwayat')
            ->assertOk()
            ->assertJsonMissingPath('data.0.assigned_petugas_id')
            ->assertJsonPath('data.0.riwayat_status.0.status', 'Sedang Diproses')
            ->assertJsonPath(
                'data.0.riwayat_status.0.pesan',
                'Pesan historis yang tidak menjadi sumber notifikasi.'
            )
            ->assertJsonMissingPath('data.0.riwayat_status.0.catatan_internal')
            ->assertJsonMissingPath('data.0.riwayat_status.0.assigned_petugas_id');
        $reportList->assertDontSee('Field internal pada riwayat.');

        $latestReport = $this->withToken($token)->getJson('/api/laporan-terakhir')
            ->assertOk()
            ->assertJsonMissingPath('data.assigned_petugas_id')
            ->assertJsonMissingPath('data.riwayat_status.0.catatan_internal')
            ->assertJsonMissingPath('data.riwayat_status.0.assigned_petugas_id');
        $this->withToken($token)->deleteJson("/api/notifikasi/{$owner->id}/{$reportId}")
            ->assertOk();
        $this->withToken($token)->getJson("/api/notifikasi/{$owner->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_mobile_users_must_resolve_their_active_report_before_submitting_another(): void
    {
        $owner = $this->createUser('active-report-owner@example.test');
        $token = $owner->createToken('flutter-app')->plainTextToken;
        $reportData = [
            'kategori' => 'Kekerasan',
            'lokasi_kejadian' => 'Bandung',
            'tanggal_kejadian' => '2026-11-01',
            'kronologi' => 'Laporan pertama.',
        ];

        $created = $this->withToken($token)->postJson('/api/lapor', $reportData)
            ->assertCreated();
        $firstReportId = $created->json('data.id_laporan');

        $this->withToken($token)->postJson('/api/lapor', array_merge($reportData, [
            'kronologi' => 'Laporan kedua sebelum selesai.',
        ]))->assertUnprocessable()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Anda masih memiliki pengaduan yang sedang ditangani.');

        Laporan::where('id_laporan', $firstReportId)->update([
            'status_penanganan' => 'Sedang Diproses',
        ]);
        $this->withToken($token)->postJson('/api/lapor', array_merge($reportData, [
            'kronologi' => 'Laporan kedua saat sedang diproses.',
        ]))->assertUnprocessable();

        Laporan::where('id_laporan', $firstReportId)->update([
            'status_penanganan' => 'Selesai',
        ]);
        $secondReport = $this->withToken($token)->postJson('/api/lapor', array_merge($reportData, [
            'kronologi' => 'Laporan setelah selesai.',
        ]))->assertCreated();

        Laporan::where('id_laporan', $secondReport->json('data.id_laporan'))->update([
            'status_penanganan' => 'Ditolak',
        ]);
        $this->withToken($token)->postJson('/api/lapor', array_merge($reportData, [
            'kronologi' => 'Laporan setelah ditolak.',
        ]))->assertCreated();

        $this->assertSame(3, $owner->laporans()->count());
    }

    public function test_deleting_a_reporter_keeps_their_report_and_clears_its_owner_reference(): void
    {
        $owner = $this->createUser('deleted-report-owner@example.test');
        $report = Laporan::create([
            'id_pengguna' => $owner->id,
            'kategori' => 'Kekerasan',
        ]);

        $this->assertTrue($report->pelapor->is($owner));

        $owner->delete();

        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'id_pengguna' => null,
        ]);
    }

    public function test_reports_without_a_reporter_do_not_default_to_user_one(): void
    {
        $report = Laporan::create(['kategori' => 'Laporan anonim']);

        $this->assertNull($report->id_pengguna);
    }

    public function test_deleting_a_report_cascades_its_evidence_and_status_history(): void
    {
        $owner = $this->createUser('cascade-report-owner@example.test');
        $report = Laporan::create([
            'id_pengguna' => $owner->id,
            'kategori' => 'Kekerasan',
            'bukti_lampiran' => 'laporan/1/bukti.jpg',
            'riwayat_status' => [[
                'status' => 'Menunggu Verifikasi',
                'pada' => now()->toIso8601String(),
            ]],
        ]);
        $evidenceId = $report->evidenceFiles()->value('id');
        $historyId = $report->statusHistoryEntries()->value('id');

        $report->delete();

        $this->assertDatabaseMissing('laporan_bukti', ['id' => $evidenceId]);
        $this->assertDatabaseMissing('laporan_riwayat_status', ['id' => $historyId]);
    }

    public function test_notification_message_uses_status_instead_of_historical_message(): void
    {
        $owner = $this->createUser('message-owner@example.test');
        $report = Laporan::create([
            'id_pengguna' => $owner->id,
            'kategori' => 'Kekerasan',
            'status_penanganan' => 'Sedang Diproses',
            'riwayat_status' => [[
                'status' => 'Sedang Diproses',
                'pesan' => 'Pesan historis lama.',
                'pada' => now()->toIso8601String(),
                'oleh' => 'Petugas',
            ]],
        ]);
        $token = $owner->createToken('flutter-app')->plainTextToken;

        $this->withToken($token)->getJson("/api/notifikasi/{$owner->id}")
            ->assertOk()
            ->assertJsonPath('data.0.status_penanganan', 'Sedang Diproses')
            ->assertJsonPath('data.0.pesan', 'Petugas sedang meninjau laporan Anda.')
            ->assertJsonMissingPath('data.0.riwayat_status');

        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
        ]);
        $this->assertSame(
            'Pesan historis lama.',
            $report->fresh()->riwayat_status[0]['pesan']
        );

        Laporan::where('id_laporan', $report->id_laporan)
            ->update(['status_penanganan' => 'Diproses']);
        $this->withToken($token)->getJson("/api/notifikasi/{$owner->id}")
            ->assertOk()
            ->assertJsonPath('data.0.status_penanganan', 'Diproses')
            ->assertJsonPath('data.0.pesan', 'Laporan Anda sedang ditindaklanjuti oleh petugas.');
    }

    public function test_mobile_report_creation_persists_a_database_notification(): void
    {
        $owner = $this->createUser('mobile-notification-owner@example.test');
        $report = $this->createMobileReportFor($owner);
        $notification = $owner->notifications()->firstOrFail();

        $this->assertSame(MobileReportNotification::class, $notification->type);
        $this->assertSame([
            'event' => MobileReportNotification::EVENT_CREATED,
            'report_id' => $report->id_laporan,
            'report_number' => $report->nomor_laporan,
            'status' => 'Menunggu Verifikasi',
            'message' => 'Laporan Anda telah diterima dan menunggu verifikasi.',
        ], $notification->data);
    }

    public function test_mobile_notification_api_is_scoped_and_supports_unread_and_read_state(): void
    {
        $owner = $this->createUser('mobile-notification-api-owner@example.test');
        $other = $this->createUser('mobile-notification-api-other@example.test');
        $ownerReport = $this->createMobileReportFor($owner);
        $otherReport = $this->createMobileReportFor($other);
        $owner->notify(new PenugasanAwalPetugasNotification(
            (int) $ownerReport->id_laporan,
            $ownerReport->nomor_laporan,
            now()->toIso8601String()
        ));

        $ownerNotification = $owner->notifications()
            ->where('type', MobileReportNotification::class)
            ->firstOrFail();
        $otherNotification = $other->notifications()
            ->where('type', MobileReportNotification::class)
            ->firstOrFail();
        $ownerToken = $owner->createToken('flutter-app')->plainTextToken;

        $this->resetAuthGuard();
        $this->withToken($ownerToken)->getJson('/api/notifikasi')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.report_id', $ownerReport->id_laporan)
            ->assertJsonMissing(['report_id' => $otherReport->id_laporan]);
        $this->withToken($ownerToken)->getJson('/api/notifikasi/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);

        $this->withToken($ownerToken)
            ->patchJson("/api/notifikasi/{$otherNotification->id}/read")
            ->assertNotFound();
        $this->assertNull($otherNotification->fresh()->read_at);

        $this->withToken($ownerToken)
            ->patchJson("/api/notifikasi/{$ownerNotification->id}/read")
            ->assertOk()
            ->assertJsonPath('data.id', $ownerNotification->id);
        $this->assertNotNull($ownerNotification->fresh()->read_at);
        $this->withToken($ownerToken)->getJson('/api/notifikasi/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_admin_status_notifications_are_created_only_for_real_mobile_report_transitions(): void
    {
        $owner = $this->createUser('mobile-admin-status-owner@example.test');
        $report = $this->createMobileReportFor($owner);
        $admin = User::create([
            'name' => 'Admin Notifikasi',
            'email' => 'mobile-admin-status@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'admin',
        ]);

        $this->actingAs($admin)
            ->put("/laporan/{$report->id_laporan}/status", [
                'status_penanganan' => 'Menunggu Verifikasi',
            ])
            ->assertRedirect();
        $this->assertSame(
            1,
            $owner->notifications()->where('type', MobileReportNotification::class)->count()
        );

        $this->actingAs($admin)
            ->put("/laporan/{$report->id_laporan}/status", [
                'status_penanganan' => 'Ditolak',
            ])
            ->assertRedirect();
        $this->assertSame(
            2,
            $owner->notifications()->where('type', MobileReportNotification::class)->count()
        );

        $statusNotification = $owner->notifications()
            ->where('type', MobileReportNotification::class)
            ->where('data->event', MobileReportNotification::EVENT_STATUS_CHANGED)
            ->firstOrFail();
        $this->assertSame('Ditolak', $statusNotification->data['status']);
        $this->assertSame(
            'Laporan Anda ditolak. Silakan periksa detail laporan untuk informasi lebih lanjut.',
            $statusNotification->data['message']
        );

        $this->actingAs($admin)
            ->put("/laporan/{$report->id_laporan}/status", [
                'status_penanganan' => 'Ditolak',
            ])
            ->assertRedirect();
        $this->assertSame(
            2,
            $owner->notifications()->where('type', MobileReportNotification::class)->count()
        );
    }

    public function test_petugas_status_transition_notifies_mobile_report_owner_once(): void
    {
        $owner = $this->createUser('mobile-petugas-status-owner@example.test');
        $report = $this->createMobileReportFor($owner);
        $petugas = User::create([
            'name' => 'Petugas Notifikasi',
            'email' => 'mobile-petugas-status@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'petugas',
            'is_active' => true,
        ]);
        $admin = User::create([
            'name' => 'Admin Penugasan',
            'email' => 'mobile-petugas-admin@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'admin',
        ]);

        $this->actingAs($admin)
            ->put("/laporan/{$report->id_laporan}/status", [
                'status_penanganan' => 'Sedang Diproses',
                'assigned_petugas_id' => $petugas->id,
            ])
            ->assertRedirect();
        $this->resetAuthGuard();

        $petugasToken = $petugas->createToken('flutter-petugas')->plainTextToken;
        $this->withToken($petugasToken)
            ->patchJson("/api/petugas/laporan/{$report->id_laporan}/penanganan", [
                'status_penanganan' => 'Diproses',
            ])
            ->assertOk();

        $this->assertSame(
            3,
            $owner->notifications()->where('type', MobileReportNotification::class)->count()
        );
        $statusNotification = $owner->notifications()
            ->where('type', MobileReportNotification::class)
            ->where('data->event', MobileReportNotification::EVENT_STATUS_CHANGED)
            ->where('data->status', 'Diproses')
            ->firstOrFail();
        $this->assertSame(
            'Laporan Anda sedang ditindaklanjuti oleh petugas.',
            $statusNotification->data['message']
        );

        $this->withToken($petugasToken)
            ->patchJson("/api/petugas/laporan/{$report->id_laporan}/penanganan", [
                'status_penanganan' => 'Diproses',
            ])
            ->assertUnprocessable();
        $this->assertSame(
            3,
            $owner->notifications()->where('type', MobileReportNotification::class)->count()
        );
    }

    public function test_web_report_creation_and_status_change_do_not_create_mobile_notifications(): void
    {
        Storage::fake('local');
        $owner = $this->createUser('web-report-notification-owner@example.test');

        $this->actingAs($owner)->post('/pelapor/pengaduan', [
            'kategori' => 'Kekerasan terhadap Perempuan',
            'sebagai' => 'Korban',
            'lokasi_kejadian' => 'Bandung Kota',
            'tanggal_kejadian' => today()->toDateString(),
            'kronologi' => str_repeat('Uraian kejadian untuk pengujian laporan web. ', 3),
            'foto' => [UploadedFile::fake()->image('bukti.jpg')],
        ])->assertRedirect();

        $report = $owner->laporans()->firstOrFail();
        $this->assertSame(0, $owner->notifications()->count());

        $admin = User::create([
            'name' => 'Admin Laporan Web',
            'email' => 'web-report-notification-admin@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'admin',
        ]);
        $this->actingAs($admin)
            ->put("/laporan/{$report->id_laporan}/status", [
                'status_penanganan' => 'Ditolak',
            ])
            ->assertRedirect();

        $this->assertSame(0, $owner->notifications()->count());
    }

    public function test_mobile_unresolved_reports_block_new_reports_but_terminal_statuses_allow_them(): void
    {
        $owner = $this->createUser('unresolved-report-owner@example.test');
        $token = $owner->createToken('flutter-app')->plainTextToken;
        $reportData = [
            'kategori' => 'Kekerasan',
            'lokasi_kejadian' => 'Bandung',
            'tanggal_kejadian' => '2026-11-01',
            'kronologi' => 'Laporan untuk pengujian aturan unresolved.',
        ];
        $existing = Laporan::create([
            'id_pengguna' => $owner->id,
            'kategori' => 'Kekerasan',
            'status_penanganan' => 'Menunggu Verifikasi',
        ]);

        $this->withToken($token)->postJson('/api/lapor', $reportData)
            ->assertUnprocessable()
            ->assertJsonPath('status', 'error');
        $this->assertSame(1, Laporan::where('id_pengguna', $owner->id)->count());

        $existing->update(['status_penanganan' => 'Sedang Diproses']);
        $this->withToken($token)->postJson('/api/lapor', $reportData)
            ->assertUnprocessable()
            ->assertJsonPath('status', 'error');
        $this->assertSame(1, Laporan::where('id_pengguna', $owner->id)->count());

        $existing->update(['status_penanganan' => 'Selesai']);
        $completedResponse = $this->withToken($token)->postJson('/api/lapor', $reportData)
            ->assertCreated();
        $this->assertSame(2, Laporan::where('id_pengguna', $owner->id)->count());
        Laporan::findOrFail($completedResponse->json('data.id_laporan'))
            ->update(['status_penanganan' => 'Ditolak']);

        $this->withToken($token)->postJson('/api/lapor', $reportData)
            ->assertCreated();
        $this->assertSame(3, Laporan::where('id_pengguna', $owner->id)->count());
    }

    public function test_mobile_report_evidence_size_limit_is_three_megabytes(): void
    {
        Storage::fake('local');
        $owner = $this->createUser('evidence-size-owner@example.test');
        $token = $owner->createToken('flutter-app')->plainTextToken;
        $reportData = [
            'kategori' => 'Kekerasan',
            'sebagai' => 'Korban',
            'lokasi_kejadian' => 'Bandung',
            'tanggal_kejadian' => '2026-11-01',
            'kronologi' => 'Laporan untuk pengujian.',
        ];
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII='
        );
        $fileWithSize = static function (string $name, int $size) use ($png): UploadedFile {
            return UploadedFile::fake()->createWithContent(
                $name,
                $png.str_repeat("\0", $size - strlen($png))
            );
        };

        $firstReportResponse = $this->withToken($token)->post('/api/lapor', $reportData + [
            'bukti_lampiran' => [
                $fileWithSize('bukti.png', 3072 * 1024),
            ],
        ], ['Accept' => 'application/json'])->assertCreated();
        Laporan::findOrFail($firstReportResponse->json('data.id_laporan'))
            ->update(['status_penanganan' => 'Selesai']);

        $this->withToken($token)->post('/api/lapor', $reportData + [
            'bukti_lampiran' => [
                $fileWithSize('bukti-besar.png', 3072 * 1024 + 1),
            ],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bukti_lampiran.0']);
    }

    public function test_mobile_owner_can_load_private_evidence_but_other_users_cannot(): void
    {
        Storage::fake('local');
        $owner = $this->createUser('evidence-owner@example.test');
        $other = $this->createUser('evidence-other@example.test');
        $ownerToken = $owner->createToken('flutter-app')->plainTextToken;
        $otherToken = $other->createToken('flutter-app')->plainTextToken;

        $report = Laporan::create([
            'id_pengguna' => $owner->id,
            'nomor_laporan' => 'LAP-EVIDENCE-001',
            'kategori' => 'Kekerasan',
            'status_penanganan' => 'Menunggu Verifikasi',
            'bukti_lampiran' => null,
        ]);
        $path = 'laporan/'.$report->id_laporan.'/bukti.jpg';
        $report->bukti_lampiran = $path;
        $report->save();
        Storage::disk('local')->put($path, 'image-content');

        Auth::forgetGuards();
        $this->withToken($ownerToken)
            ->get("/api/laporan/{$report->id_laporan}/bukti/0")
            ->assertOk()
            ->assertHeader('Content-Disposition');

        Auth::forgetGuards();
        $this->withToken($otherToken)
            ->get("/api/laporan/{$report->id_laporan}/bukti/0")
            ->assertNotFound();
    }

    public function test_mobile_user_can_delete_only_an_unprocessed_report(): void
    {
        Storage::fake('local');
        $user = $this->createUser('delete-report@example.test');
        $token = $user->createToken('flutter-app')->plainTextToken;
        $pending = Laporan::create([
            'id_pengguna' => $user->id,
            'nomor_laporan' => 'LAP-PENDING-001',
            'kategori' => 'Kekerasan',
            'status_penanganan' => 'Menunggu Verifikasi',
            'bukti_lampiran' => 'laporan/1/bukti.jpg',
        ]);
        Storage::disk('local')->put('laporan/1/bukti.jpg', 'bukti');

        $this->withToken($token)->deleteJson("/api/laporan/{$pending->id_laporan}")
            ->assertOk()
            ->assertJsonPath('status', 'success');
        $this->assertDatabaseMissing('laporan', ['id_laporan' => $pending->id_laporan]);
        Storage::disk('local')->assertMissing('laporan/1/bukti.jpg');

        $processing = Laporan::create([
            'id_pengguna' => $user->id,
            'kategori' => 'Kekerasan',
            'status_penanganan' => 'Sedang Diproses',
        ]);
        $this->withToken($token)->deleteJson("/api/laporan/{$processing->id_laporan}")
            ->assertUnprocessable();
        $this->assertDatabaseHas('laporan', ['id_laporan' => $processing->id_laporan]);
    }

    public function test_mobile_information_only_returns_published_content_available_today(): void
    {
        $published = Informasi::create([
            'judul' => 'Konten terbit',
            'konten' => 'Konten untuk pengguna.',
            'status' => 'published',
            'tanggal_publish' => today(),
        ]);
        Informasi::create([
            'judul' => 'Konten draf',
            'konten' => 'Belum untuk pengguna.',
            'status' => 'draf',
            'tanggal_publish' => today(),
        ]);
        Informasi::create([
            'judul' => 'Konten mendatang',
            'konten' => 'Belum waktunya tampil.',
            'status' => 'published',
            'tanggal_publish' => today()->addDay(),
        ]);

        $this->getJson('/api/informasi')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('data.0.judul', 'Konten terbit')
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 1)
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('total', 1);
    }

    public function test_mobile_information_is_paginated_by_ten_articles(): void
    {
        foreach (range(1, 12) as $index) {
            Informasi::create([
                'judul' => 'Edukasi '.$index,
                'konten' => 'Konten '.$index,
                'status' => 'published',
                'tanggal_publish' => today(),
            ]);
        }

        $this->getJson('/api/informasi?page=1')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('total', 12);

        $this->getJson('/api/informasi?page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('current_page', 2)
            ->assertJsonPath('last_page', 2);
    }

    public function test_mobile_information_includes_a_url_for_uploaded_images(): void
    {
        Storage::fake('public');
        $gambarPath = UploadedFile::fake()->image('edukasi.png')->store('informasi', 'public');
        $published = Informasi::create([
            'judul' => 'Gambar terbit',
            'konten' => 'Informasi bergambar.',
            'status' => 'published',
            'tanggal_publish' => today(),
            'gambar' => $gambarPath,
        ]);

        $response = $this->getJson('/api/informasi')
            ->assertOk()
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('data.0.gambar', $gambarPath);

        $gambarUrl = $response->json('data.0.gambar_url');
        $this->assertIsString($gambarUrl);
        $this->assertSame(
            '/api/informasi/'.$published->id.'/gambar',
            parse_url($gambarUrl, PHP_URL_PATH)
        );
    }

    public function test_mobile_information_image_endpoint_serves_the_image_with_cors_headers(): void
    {
        Storage::fake('public');
        $gambarPath = UploadedFile::fake()->image('edukasi.png')->store('informasi', 'public');
        $published = Informasi::create([
            'judul' => 'Gambar terbit',
            'konten' => 'Informasi bergambar.',
            'status' => 'published',
            'tanggal_publish' => today(),
            'gambar' => $gambarPath,
        ]);

        $this->withHeader('Origin', 'http://localhost:5000')
            ->get('/api/informasi/'.$published->id.'/gambar')
            ->assertOk()
            ->assertHeader('content-type', 'image/png')
            ->assertHeader('access-control-allow-origin', 'http://localhost:5000');
    }

    public function test_mobile_information_includes_a_url_for_uploaded_videos(): void
    {
        $published = Informasi::create([
            'judul' => 'Video terbit',
            'konten' => 'Video untuk pengguna.',
            'status' => 'published',
            'tanggal_publish' => today(),
            'video_path' => 'informasi/videos/edukasi.mp4',
        ]);

        $this->getJson('http://localhost/api/informasi')
            ->assertOk()
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('data.0.video_file_url', 'http://localhost/storage/informasi/videos/edukasi.mp4');
    }

    public function test_mobile_report_numbers_are_sequential_per_day(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 2)->setTime(12, 0));
        $user = $this->createUser('numbering@example.test');
        $token = $user->createToken('flutter-app')->plainTextToken;
        $report = [
            'kategori' => 'Kekerasan',
            'lokasi_kejadian' => 'Bandung',
            'tanggal_kejadian' => '2026-11-02',
            'kronologi' => 'Laporan untuk pengujian nomor.',
        ];

        $firstReport = $this->withToken($token)->postJson('/api/lapor', $report)
            ->assertCreated()
            ->assertJsonPath('data.nomor_laporan', 'LAP-20261102-001');
        Laporan::findOrFail($firstReport->json('data.id_laporan'))
            ->update(['status_penanganan' => 'Selesai']);

        $secondReport = $this->withToken($token)->postJson('/api/lapor', array_merge($report, [
            'kronologi' => 'Laporan kedua untuk pengujian nomor.',
        ]))->assertCreated()
            ->assertJsonPath('data.nomor_laporan', 'LAP-20261102-002');
        Laporan::findOrFail($secondReport->json('data.id_laporan'))
            ->update(['status_penanganan' => 'Ditolak']);
        $this->travelTo(now()->addDay());
        $thirdReport = $this->withToken($token)->postJson('/api/lapor', array_merge($report, [
            'kronologi' => 'Laporan hari berikutnya untuk pengujian nomor.',
        ]))->assertCreated()
            ->assertJsonPath('data.nomor_laporan', 'LAP-20261103-001');
        Laporan::findOrFail($thirdReport->json('data.id_laporan'))
            ->update(['status_penanganan' => 'Selesai']);
    }

    public function test_mobile_report_endpoints_require_authentication(): void
    {
        $this->getJson('/api/riwayat')->assertUnauthorized();
        $this->postJson('/api/lapor', [])->assertUnauthorized();
    }

    public function test_disabled_accounts_cannot_log_in_or_use_existing_mobile_tokens(): void
    {
        $user = $this->createUser('disabled@example.test');
        $token = $user->createToken('flutter-app')->plainTextToken;
        $admin = User::create([
            'name' => 'Admin SAPA',
            'email' => 'admin-disable@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'admin',
        ]);

        $this->actingAs($admin)->get('/pengguna')
            ->assertOk()
            ->assertSee('Status Akun')
            ->assertSee('Aktif')
            ->assertSee('Nonaktifkan');
        $this->patch("/pengguna/{$user->id}/status")
            ->assertRedirect();
        $this->assertDatabaseHas('user', ['id' => $user->id, 'is_active' => false]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertUnauthorized();
        Auth::logout();
        $this->withToken($token)->getJson('/api/riwayat')->assertUnauthorized();

        $this->actingAs($admin);
        $this->patch("/pengguna/{$user->id}/status")->assertRedirect();
        $this->assertDatabaseHas('user', ['id' => $user->id, 'is_active' => true]);
        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertOk();
    }

    public function test_mobile_logout_revokes_the_current_token(): void
    {
        $user = $this->createUser('logout@example.test');
        $token = $user->createToken('flutter-app');

        $this->withToken($token->plainTextToken)
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
    }

    public function test_mobile_profile_and_password_can_only_be_changed_by_the_owner(): void
    {
        $owner = $this->createUser('owner@example.test');
        $token = $owner->createToken('flutter-app')->plainTextToken;

        $this->withToken($token)->putJson("/api/pengguna/{$owner->id}/profil", [
            'name' => 'Nama Baru',
            'email' => 'email-tidak-boleh-diubah@example.test',
            'no_hp' => '081234567891',
            'alamat' => 'Alamat rumah baru',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.no_hp', '081234567891')
            ->assertJsonPath('data.alamat', 'Alamat rumah baru')
            ->assertJsonPath('data.email', 'owner@example.test');
        $this->assertDatabaseHas('user', [
            'id' => $owner->id,
            'email' => 'owner@example.test',
            'alamat' => 'Alamat rumah baru',
        ]);

        $this->withToken($token)->putJson("/api/pengguna/{$owner->id}/password", [
            'password_lama' => 'password123',
            'password_baru' => 'newpassword123',
            'password_baru_confirmation' => 'newpassword123',
        ])->assertOk();

        $this->withToken($token)->getJson('/api/notifikasi/'.($owner->id + 1))
            ->assertForbidden();
    }

    private function createUser(string $email): User
    {
        return User::create([
            'name' => 'Pelapor Uji',
            'nik' => str_pad((string) random_int(1, 9999999999999999), 16, '0', STR_PAD_LEFT),
            'email' => $email,
            'no_hp' => '08'.random_int(100000000, 999999999),
            'role' => 'pengguna',
            'password' => Hash::make('password123'),
            'email_verified_at' => now(),
        ]);
    }

    private function createMobileReportFor(User $owner): Laporan
    {
        $this->resetAuthGuard();
        $response = $this->withToken($owner->createToken('flutter-app')->plainTextToken)
            ->postJson('/api/lapor', [
                'kategori' => 'Kekerasan',
                'lokasi_kejadian' => 'Bandung',
                'tanggal_kejadian' => '2026-11-01',
                'kronologi' => 'Laporan mobile untuk pengujian notifikasi database.',
            ])
            ->assertCreated();

        return Laporan::findOrFail($response->json('data.id_laporan'));
    }

    private function resetAuthGuard(): void
    {
        $this->flushHeaders();
        Auth::forgetGuards();
    }
}
