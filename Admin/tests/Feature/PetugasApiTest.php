<?php

namespace Tests\Feature;

use App\Models\Laporan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PetugasApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_active_petugas_can_use_the_petugas_login(): void
    {
        $petugas = $this->createUser('petugas@example.test', 'petugas');
        $inactivePetugas = $this->createUser('inactive@example.test', 'petugas', false);
        $pengguna = $this->createUser('pengguna@example.test');
        $admin = $this->createUser('admin@example.test', 'admin');

        $loginResponse = $this->postJson('/api/petugas/login', [
            'email' => $petugas->email,
            'password' => 'Password123!',
        ])->assertOk()
            ->assertJsonPath('data.role', 'petugas')
            ->assertJsonPath('data.id', $petugas->id)
            ->assertJsonPath('data.no_id_card', $petugas->no_id_card)
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'no_id_card', 'role', 'token']])
            ->assertJsonMissingPath('data.nik')
            ->assertJsonMissingPath('data.alamat')
            ->assertJsonMissingPath('data.tanggal_lahir')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');
        $this->assertSame(
            ['id', 'name', 'email', 'no_id_card', 'role', 'token'],
            array_keys($loginResponse->json('data'))
        );

        foreach ([$inactivePetugas, $pengguna, $admin] as $account) {
            $this->postJson('/api/petugas/login', [
                'email' => $account->email,
                'password' => 'Password123!',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/login', [
            'email' => $petugas->email,
            'password' => 'Password123!',
        ])->assertUnauthorized();

        $this->postJson('/api/register', [
            'name' => 'Pendaftar Uji',
            'nik' => '3201010101010001',
            'no_hp' => '081234567890',
            'email' => 'public-registration@example.test',
            'password' => 'Password123!',
            'role' => 'petugas',
        ])->assertCreated()
            ->assertJsonPath('data.email', 'public-registration@example.test');
        $this->assertDatabaseHas('user', [
            'email' => 'public-registration@example.test',
            'email_verified_at' => null,
        ]);
    }

    public function test_active_petugas_can_change_own_password_with_current_password(): void
    {
        $petugas = $this->createUser('password-owner@example.test', 'petugas');
        $otherPetugas = $this->createUser('password-other@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $newPassword = 'NewPassword123!';

        $this->withToken($token)->putJson('/api/petugas/password', [
            'user_id' => $otherPetugas->id,
            'password_lama' => 'Password123!',
            'password_baru' => $newPassword,
            'password_baru_confirmation' => $newPassword,
        ])->assertOk()->assertExactJson([
            'status' => 'success',
            'message' => 'Password berhasil diubah.',
        ]);

        $this->assertTrue(Hash::check($newPassword, $petugas->fresh()->password));
        $this->assertFalse(Hash::check('Password123!', $petugas->fresh()->password));
        $this->assertTrue(Hash::check('Password123!', $otherPetugas->fresh()->password));
    }

    public function test_petugas_password_change_rejects_an_incorrect_current_password(): void
    {
        $petugas = $this->createUser('password-wrong-current@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;

        $this->withToken($token)->putJson('/api/petugas/password', [
            'password_lama' => 'WrongPassword123!',
            'password_baru' => 'NewPassword123!',
            'password_baru_confirmation' => 'NewPassword123!',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Password lama tidak sesuai.');

        $this->assertTrue(Hash::check('Password123!', $petugas->fresh()->password));
    }

    public function test_petugas_password_change_rejects_a_new_password_shorter_than_eight_characters(): void
    {
        $petugas = $this->createUser('password-short@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;

        $this->withToken($token)->putJson('/api/petugas/password', [
            'password_lama' => 'Password123!',
            'password_baru' => 'short7!',
            'password_baru_confirmation' => 'short7!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password_baru');

        $this->assertTrue(Hash::check('Password123!', $petugas->fresh()->password));
    }

    public function test_petugas_password_change_rejects_a_mismatched_confirmation(): void
    {
        $petugas = $this->createUser('password-confirmation@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;

        $this->withToken($token)->putJson('/api/petugas/password', [
            'password_lama' => 'Password123!',
            'password_baru' => 'NewPassword123!',
            'password_baru_confirmation' => 'DifferentPassword123!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password_baru');

        $this->assertTrue(Hash::check('Password123!', $petugas->fresh()->password));
    }

    public function test_only_authenticated_active_petugas_can_change_a_password(): void
    {
        $pengguna = $this->createUser('password-role-user@example.test');
        $inactivePetugas = $this->createUser(
            'password-inactive-petugas@example.test',
            'petugas',
            false
        );
        $passwordRequest = [
            'password_lama' => 'Password123!',
            'password_baru' => 'NewPassword123!',
            'password_baru_confirmation' => 'NewPassword123!',
        ];

        $this->putJson('/api/petugas/password', $passwordRequest)
            ->assertUnauthorized();

        $this->resetAuthGuard();
        $this->withToken($pengguna->createToken('flutter-app')->plainTextToken)
            ->putJson('/api/petugas/password', $passwordRequest)
            ->assertForbidden();

        $this->resetAuthGuard();
        $this->withToken($inactivePetugas->createToken('flutter-petugas')->plainTextToken)
            ->putJson('/api/petugas/password', $passwordRequest)
            ->assertForbidden();

        $this->assertTrue(Hash::check('Password123!', $pengguna->fresh()->password));
        $this->assertTrue(Hash::check('Password123!', $inactivePetugas->fresh()->password));
    }

    public function test_petugas_can_login_on_multiple_devices_without_revoking_previous_tokens(): void
    {
        $petugas = $this->createUser('multiple-devices@example.test', 'petugas');

        $firstLogin = $this->postJson('/api/petugas/login', [
            'email' => $petugas->email,
            'password' => 'Password123!',
        ])->assertOk();
        $firstToken = $firstLogin->json('data.token');

        $secondLogin = $this->postJson('/api/petugas/login', [
            'email' => $petugas->email,
            'password' => 'Password123!',
        ])->assertOk();
        $secondToken = $secondLogin->json('data.token');

        $this->assertNotSame($firstToken, $secondToken);

        $this->resetAuthGuard();
        $this->withToken($firstToken)->getJson('/api/petugas/laporan')->assertOk();
        $this->resetAuthGuard();
        $this->withToken($secondToken)->getJson('/api/petugas/laporan')->assertOk();
    }

    public function test_mobile_and_petugas_api_routes_are_limited_to_their_roles(): void
    {
        $petugas = $this->createUser('role-petugas@example.test', 'petugas');
        $pengguna = $this->createUser('role-pengguna@example.test');
        $admin = $this->createUser('role-admin@example.test', 'admin');

        $petugasToken = $petugas->createToken('flutter-petugas')->plainTextToken;
        $penggunaToken = $pengguna->createToken('flutter-app')->plainTextToken;
        $adminToken = $admin->createToken('admin-test')->plainTextToken;

        $this->resetAuthGuard();
        $this->withToken($petugasToken)->getJson('/api/petugas/laporan')->assertOk();
        $this->resetAuthGuard();
        $this->withToken($petugasToken)->getJson('/api/riwayat')->assertForbidden();
        $this->resetAuthGuard();
        $this->withToken($penggunaToken)->getJson('/api/petugas/laporan')->assertForbidden();
        $this->resetAuthGuard();
        $this->withToken($penggunaToken)->getJson('/api/riwayat')->assertOk();
        $this->resetAuthGuard();
        $this->withToken($adminToken)->getJson('/api/petugas/laporan')->assertForbidden();
        $this->resetAuthGuard();
        $this->withToken($adminToken)->getJson('/api/riwayat')->assertForbidden();
        $this->resetAuthGuard();
        $this->withHeaders(['Authorization' => ''])->getJson('/api/petugas/laporan')->assertUnauthorized();

        $inactivePetugas = $this->createUser('inactive-route@example.test', 'petugas', false);
        $inactiveToken = $inactivePetugas->createToken('flutter-petugas')->plainTextToken;
        $this->resetAuthGuard();
        $this->withToken($inactiveToken)->getJson('/api/petugas/laporan')->assertForbidden();
    }

    public function test_petugas_can_list_only_own_assignment_notifications_including_read_items(): void
    {
        $petugas = $this->createUser('notifications-list-owner@example.test', 'petugas');
        $otherPetugas = $this->createUser('notifications-list-other@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $otherToken = $otherPetugas->createToken('flutter-petugas')->plainTextToken;
        $unread = $this->createInitialAssignmentNotification($petugas, 101);
        $read = $this->createInitialAssignmentNotification($petugas, 102);
        $read->markAsRead();
        $otherEventId = $this->insertNotificationWithEvent($petugas, 'other_event');
        $otherPetugasNotification = $this->createInitialAssignmentNotification($otherPetugas, 103);

        $this->resetAuthGuard();
        $response = $this->withToken($token)
            ->getJson('/api/petugas/notifikasi?user_id='.$otherPetugas->id.'&recipient_id='.$otherPetugas->id)
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('pagination.per_page', 15)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 1)
            ->assertJsonPath('pagination.has_more', false);

        $items = $response->json('data');
        $this->assertCount(2, $items);
        $this->assertEqualsCanonicalizing(
            [$unread->id, $read->id],
            array_column($items, 'id')
        );
        $this->assertNotContains($otherEventId, array_column($items, 'id'));
        $this->assertNotContains($otherPetugasNotification->id, array_column($items, 'id'));
        foreach ($items as $item) {
            $this->assertSame(
                [
                    'id',
                    'event',
                    'report_id',
                    'report_number',
                    'assigned_at',
                    'read_at',
                    'created_at',
                ],
                array_keys($item)
            );
        }
        $itemsById = collect($items)->keyBy('id');
        $this->assertSame('initial_assignment', $itemsById[$unread->id]['event']);
        $this->assertNull($itemsById[$unread->id]['read_at']);
        $this->assertNotNull($itemsById[$read->id]['read_at']);
        $this->assertSame(101, $itemsById[$unread->id]['report_id']);
        $this->assertSame('LAP-101', $itemsById[$unread->id]['report_number']);
        $this->assertSame($unread->data['assigned_at'], $itemsById[$unread->id]['assigned_at']);
        $this->assertNotEmpty($itemsById[$unread->id]['created_at']);

        $this->resetAuthGuard();
        $otherResponse = $this->withToken($otherToken)
            ->getJson('/api/petugas/notifikasi')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1);
        $otherItems = $otherResponse->json('data');
        $this->assertEqualsCanonicalizing(
            [$otherPetugasNotification->id],
            array_column($otherItems, 'id')
        );
    }

    public function test_petugas_notification_list_paginates_fifteen_items_with_metadata(): void
    {
        $petugas = $this->createUser('notifications-pagination@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        for ($reportId = 1; $reportId <= 16; $reportId++) {
            $this->createInitialAssignmentNotification($petugas, $reportId);
        }

        $this->resetAuthGuard();
        $firstPage = $this->withToken($token)
            ->getJson('/api/petugas/notifikasi?page=1&per_page=100')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 15)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('pagination.total', 16)
            ->assertJsonPath('pagination.has_more', true);

        $this->resetAuthGuard();
        $secondPage = $this->withToken($token)
            ->getJson('/api/petugas/notifikasi?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.per_page', 15)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('pagination.total', 16)
            ->assertJsonPath('pagination.has_more', false);

        $allIds = array_merge(
            array_column($firstPage->json('data'), 'id'),
            array_column($secondPage->json('data'), 'id')
        );
        $this->assertCount(16, array_unique($allIds));
    }

    public function test_petugas_unread_count_includes_own_unread_assignment_notifications(): void
    {
        $petugas = $this->createUser('notifications-count-owner@example.test', 'petugas');
        $otherPetugas = $this->createUser('notifications-count-other@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $this->createInitialAssignmentNotification($petugas, 201);
        $read = $this->createInitialAssignmentNotification($petugas, 202);
        $read->markAsRead();
        $this->createInitialAssignmentNotification($petugas, 203);
        $this->insertNotificationWithEvent($petugas, 'other_event');
        $this->createInitialAssignmentNotification($otherPetugas, 204);

        $this->resetAuthGuard();
        $this->withToken($token)
            ->getJson('/api/petugas/notifikasi/unread-count')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.unread_count', 2);
    }

    public function test_petugas_can_mark_own_assignment_notifications_as_read_idempotently(): void
    {
        $petugas = $this->createUser('notifications-read-owner@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $notifications = [
            $this->createInitialAssignmentNotification($petugas, 301),
            $this->createInitialAssignmentNotification($petugas, 302),
            $this->createInitialAssignmentNotification($petugas, 303),
        ];

        foreach ($notifications as $notification) {
            $this->resetAuthGuard();
            $firstResponse = $this->withToken($token)
                ->patchJson("/api/petugas/notifikasi/{$notification->id}/read")
                ->assertOk()
                ->assertJsonPath('status', 'success')
                ->assertJsonPath('data.id', $notification->id);
            $readAt = $firstResponse->json('data.read_at');
            $this->assertNotEmpty($readAt);
            $this->assertNotNull($notification->fresh()->read_at);

            $this->resetAuthGuard();
            $this->withToken($token)
                ->patchJson("/api/petugas/notifikasi/{$notification->id}/read")
                ->assertOk()
                ->assertJsonPath('data.id', $notification->id)
                ->assertJsonPath('data.read_at', $readAt);
        }
    }

    public function test_petugas_cannot_mark_another_accounts_notification_as_read(): void
    {
        $petugas = $this->createUser('notifications-read-attacker@example.test', 'petugas');
        $otherPetugas = $this->createUser('notifications-read-victim@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $notification = $this->createInitialAssignmentNotification($otherPetugas, 401);

        $this->resetAuthGuard();
        $this->withToken($token)
            ->patchJson("/api/petugas/notifikasi/{$notification->id}/read")
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_notification_endpoints_validate_page_and_uuid_parameters(): void
    {
        $petugas = $this->createUser('notifications-validation@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;

        $this->resetAuthGuard();
        $this->withToken($token)
            ->getJson('/api/petugas/notifikasi?page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page');

        $this->resetAuthGuard();
        $this->withToken($token)
            ->patchJson('/api/petugas/notifikasi/not-a-uuid/read')
            ->assertNotFound();
    }

    public function test_notification_endpoints_require_authenticated_active_petugas(): void
    {
        $pengguna = $this->createUser('notifications-auth-user@example.test');
        $inactivePetugas = $this->createUser('notifications-auth-inactive@example.test', 'petugas', false);
        $validUuid = '00000000-0000-4000-8000-000000000001';
        $endpoints = [
            ['getJson', '/api/petugas/notifikasi'],
            ['getJson', '/api/petugas/notifikasi/unread-count'],
            ['patchJson', "/api/petugas/notifikasi/{$validUuid}/read"],
        ];

        foreach ($endpoints as [$method, $path]) {
            $this->resetAuthGuard();
            $this->{$method}($path)->assertUnauthorized();

            $this->resetAuthGuard();
            $this->withToken($pengguna->createToken('flutter-app')->plainTextToken)
                ->{$method}($path)
                ->assertForbidden();

            $this->resetAuthGuard();
            $this->withToken($inactivePetugas->createToken('flutter-petugas')->plainTextToken)
                ->{$method}($path)
                ->assertForbidden();
        }
    }

    public function test_petugas_only_sees_assigned_reports_without_legacy_note_fields(): void
    {
        $petugas = $this->createUser('assigned@example.test', 'petugas');
        $otherPetugas = $this->createUser('other-assigned@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;

        $assigned = $this->createReport($petugas, [
            'status_penanganan' => 'Sedang Diproses',
            'catatan_admin' => 'Catatan internal Admin.',
            'catatan_petugas' => 'Catatan internal Petugas.',
            'pesan_pelapor' => 'Pesan untuk Pelapor.',
        ]);
        $otherReport = $this->createReport($otherPetugas, [
            'status_penanganan' => 'Diproses',
            'catatan_petugas' => 'Catatan milik Petugas lain.',
        ]);
        $rejectedReport = $this->createReport($petugas, [
            'status_penanganan' => 'Ditolak',
            'catatan_petugas' => 'Catatan untuk laporan yang ditolak.',
        ]);

        $this->resetAuthGuard();
        $this->withToken($token)->getJson('/api/petugas/laporan')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_laporan', $assigned->id_laporan)
            ->assertJsonMissingPath('data.0.bukti_lampiran')
            ->assertJsonMissingPath('data.0.riwayat_status');

        $this->resetAuthGuard();
        $this->withToken($token)->getJson("/api/petugas/laporan/{$assigned->id_laporan}")
            ->assertOk()
            ->assertJsonMissingPath('data.catatan_admin')
            ->assertJsonMissingPath('data.catatan_petugas')
            ->assertJsonMissingPath('data.pesan_pelapor')
            ->assertJsonMissingPath('data.id_pengguna')
            ->assertJsonMissingPath('data.assigned_petugas_id')
            ->assertDontSee('Catatan internal Admin.')
            ->assertDontSee('Catatan internal Petugas.');

        $this->resetAuthGuard();
        $this->withToken($token)->getJson("/api/petugas/laporan/{$otherReport->id_laporan}")
            ->assertNotFound()
            ->assertDontSee('Catatan milik Petugas lain.');

        $this->resetAuthGuard();
        $this->withToken($token)->getJson("/api/petugas/laporan/{$rejectedReport->id_laporan}")
            ->assertNotFound()
            ->assertDontSee('Catatan untuk laporan yang ditolak.');
    }

    public function test_petugas_must_be_assigned_to_open_report_evidence(): void
    {
        Storage::fake('local');
        $petugas = $this->createUser('evidence-owner@example.test', 'petugas');
        $otherPetugas = $this->createUser('evidence-other@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;

        $assigned = $this->createReport($petugas);
        $otherAssigned = $this->createReport($otherPetugas);
        $assigned->bukti_lampiran = implode(',', [
            'laporan/'.$assigned->id_laporan.'/bukti.jpg',
            'laporan/'.$otherAssigned->id_laporan.'/bukti.jpg',
            'private/bukti.jpg',
            'laporan/'.$assigned->id_laporan.'/../'.$otherAssigned->id_laporan.'/bukti.jpg',
        ]);
        $assigned->save();
        Storage::disk('local')->put('laporan/'.$assigned->id_laporan.'/bukti.jpg', 'bukti privat');
        Storage::disk('local')->put('laporan/'.$otherAssigned->id_laporan.'/bukti.jpg', 'bukti petugas lain');
        Storage::disk('local')->put('private/bukti.jpg', 'file di luar direktori laporan');

        $this->resetAuthGuard();
        $response = $this->withToken($token)
            ->get("/api/petugas/laporan/{$assigned->id_laporan}/bukti/0")
            ->assertOk();
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->resetAuthGuard();
        $this->withToken($token)
            ->getJson("/api/petugas/laporan/{$otherAssigned->id_laporan}/bukti/0")
            ->assertNotFound();

        $this->resetAuthGuard();
        $this->withToken($token)
            ->getJson("/api/petugas/laporan/{$assigned->id_laporan}/bukti/1")
            ->assertNotFound();

        $this->resetAuthGuard();
        $this->withToken($token)
            ->getJson("/api/petugas/laporan/{$assigned->id_laporan}/bukti/2")
            ->assertNotFound();

        $this->resetAuthGuard();
        $this->withToken($token)
            ->getJson("/api/petugas/laporan/{$assigned->id_laporan}/bukti/3")
            ->assertNotFound();

        $this->resetAuthGuard();
        $this->withToken($token)
            ->getJson("/api/petugas/laporan/{$assigned->id_laporan}/bukti/-1")
            ->assertNotFound();
    }

    public function test_petugas_status_updates_ignore_legacy_note_fields_and_keep_them_private(): void
    {
        $petugas = $this->createUser('notes-petugas@example.test', 'petugas');
        $pelapor = $this->createUser('notes-pelapor@example.test');
        $attacker = $this->createUser('notes-attacker@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas, [
            'id_pengguna' => $pelapor->id,
            'status_penanganan' => 'Sedang Diproses',
            'catatan_admin' => 'Catatan Admin tetap internal.',
            'catatan_petugas' => 'Catatan lama yang harus tetap ada.',
            'pesan_pelapor' => 'Pesan Pelapor lama.',
            'riwayat_status' => [[
                'status' => 'Sedang Diproses',
                'pesan' => null,
                'pada' => now()->toIso8601String(),
                'oleh' => 'Admin',
                'catatan_internal' => 'Field ini tidak boleh ditampilkan ke pengguna.',
            ]],
        ]);

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson("/api/petugas/laporan/{$report->id_laporan}/penanganan", [
            'status_penanganan' => 'Diproses',
            'catatan_admin' => 'Catatan Admin palsu dari Petugas.',
            'catatan_petugas' => 'Catatan Petugas yang tidak boleh disimpan.',
            'pesan_pelapor' => 'Pesan Pelapor yang tidak boleh disimpan.',
            'assigned_petugas_id' => $attacker->id,
            'id_pengguna' => $attacker->id,
            'nomor_laporan' => 'NOMOR-MANIPULASI',
        ])->assertOk()
            ->assertJsonPath('data.status_penanganan', 'Diproses')
            ->assertJsonMissingPath('data.catatan_admin')
            ->assertJsonMissingPath('data.catatan_petugas')
            ->assertJsonMissingPath('data.pesan_pelapor')
            ->assertJsonPath('data.riwayat_status.1.pesan', null)
            ->assertJsonMissingPath('data.assigned_petugas_id');

        $report->refresh();
        $this->assertSame('Catatan lama yang harus tetap ada.', $report->catatan_petugas);
        $this->assertSame($petugas->id, $report->assigned_petugas_id);
        $this->assertSame($pelapor->id, $report->id_pengguna);
        $this->assertSame('Catatan Admin tetap internal.', $report->catatan_admin);
        $this->assertSame('Pesan Pelapor lama.', $report->pesan_pelapor);
        $this->assertNotSame('NOMOR-MANIPULASI', $report->nomor_laporan);
        $this->assertSame('Diproses', $report->riwayat_status[1]['status']);
        $this->assertNull($report->riwayat_status[1]['pesan']);
        $this->assertArrayNotHasKey('catatan_petugas', $report->riwayat_status[1]);
        $period = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->first();
        $this->assertSame('Diproses', $report->status_penanganan);
        $this->assertSame(0, DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->count());
        $this->assertNull($period);

        $this->resetAuthGuard();
        $response = $this->withToken($pelapor->createToken('flutter-app')->plainTextToken)
            ->getJson('/api/riwayat')
            ->assertOk()
            ->assertJsonPath('data.0.riwayat_status.1.pesan', null)
            ->assertJsonMissingPath('data.0.catatan_petugas')
            ->assertJsonMissingPath('data.0.catatan_admin')
            ->assertJsonMissingPath('data.0.pesan_pelapor')
            ->assertJsonMissingPath('data.0.assigned_petugas_id')
            ->assertJsonMissingPath('data.0.riwayat_status.0.catatan_internal');
        $response->assertDontSee('Catatan lama yang harus tetap ada.');
        $response->assertDontSee('Catatan Petugas yang tidak boleh disimpan.');
    }

    public function test_petugas_can_complete_an_assigned_report_but_cannot_skip_status_steps(): void
    {
        $petugas = $this->createUser('transition-petugas@example.test', 'petugas');
        $otherPetugas = $this->createUser('transition-other-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $waiting = $this->createReport($petugas, ['status_penanganan' => 'Sedang Diproses']);
        $previousActivity = now()->subMinutes(5);
        $this->createAssignmentPeriod($waiting, $petugas, $previousActivity);
        $activityBeforeInvalidTransitions = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $waiting->id_laporan)
            ->where('petugas_id', $petugas->id)
            ->value('waktu_aktivitas_terakhir');
        $processing = $this->createReport($petugas, ['status_penanganan' => 'Diproses']);
        $otherReport = $this->createReport($otherPetugas, [
            'status_penanganan' => 'Sedang Diproses',
        ]);

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson("/api/petugas/laporan/{$waiting->id_laporan}/penanganan", [
            'status_penanganan' => 'Selesai',
        ])->assertUnprocessable();
        $this->resetAuthGuard();
        $this->withToken($token)->patchJson("/api/petugas/laporan/{$waiting->id_laporan}/penanganan", [
            'status_penanganan' => 'Ditolak',
        ])->assertUnprocessable();

        $this->assertSame(
            $activityBeforeInvalidTransitions,
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $waiting->id_laporan)
                ->where('petugas_id', $petugas->id)
                ->value('waktu_aktivitas_terakhir')
        );

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson("/api/petugas/laporan/{$processing->id_laporan}/penanganan", [
            'status_penanganan' => 'Selesai',
        ])->assertOk()
            ->assertJsonPath('data.status_penanganan', 'Selesai');

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$processing->id_laporan}/penanganan",
            []
        )->assertUnprocessable();

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson("/api/petugas/laporan/{$otherReport->id_laporan}/penanganan", [
            'status_penanganan' => 'Diproses',
            'assigned_petugas_id' => $petugas->id,
        ])->assertNotFound();

        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $otherReport->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $otherPetugas->id,
        ]);
    }

    public function test_completion_transition_updates_latest_activity_time(): void
    {
        $petugas = $this->createUser('handling-completion-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas, ['status_penanganan' => 'Diproses']);
        $previousActivity = now()->subMinutes(5);
        $this->createAssignmentPeriod($report, $petugas, $previousActivity);

        $newActivity = $previousActivity->copy()->addMinute();
        Carbon::setTestNow($newActivity);
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['status_penanganan' => 'Selesai']
            )->assertOk()
                ->assertJsonPath('data.status_penanganan', 'Selesai');
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(
            $newActivity->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_aktivitas_terakhir')
        );
        $this->assertSame(
            $newActivity->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_akhir_penugasan')
        );
    }

    public function test_starting_status_transition_updates_latest_activity_time(): void
    {
        $petugas = $this->createUser('handling-status-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas);
        $previousActivity = now()->subMinutes(5);
        $this->createAssignmentPeriod($report, $petugas, $previousActivity);

        $newActivity = $previousActivity->copy()->addMinute();
        Carbon::setTestNow($newActivity);
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['status_penanganan' => 'Diproses']
            )->assertOk()
                ->assertJsonPath('data.status_penanganan', 'Diproses');
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(
            $newActivity->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_aktivitas_terakhir')
        );
        $this->assertSame(
            $newActivity->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_mulai_penanganan')
        );
    }

    public function test_existing_handling_start_time_is_not_overwritten(): void
    {
        $petugas = $this->createUser('handling-start-preserved-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas);
        $previousActivity = now()->subMinutes(5);
        $this->createAssignmentPeriod($report, $petugas, $previousActivity);
        $recordedStart = $previousActivity->copy()->subMinute();
        DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->update(['waktu_mulai_penanganan' => $recordedStart]);

        $newActivity = $previousActivity->copy()->addMinute();
        Carbon::setTestNow($newActivity);
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['status_penanganan' => 'Diproses']
            )->assertOk()
                ->assertJsonPath('data.status_penanganan', 'Diproses');
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(
            $recordedStart->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_mulai_penanganan')
        );
    }

    public function test_existing_assignment_end_time_is_not_overwritten(): void
    {
        $petugas = $this->createUser('handling-end-preserved-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas, ['status_penanganan' => 'Diproses']);
        $previousActivity = now()->subMinutes(5);
        $recordedEnd = $previousActivity->copy()->subMinute();
        $this->createAssignmentPeriod($report, $petugas, $previousActivity, $recordedEnd);

        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$report->id_laporan}/penanganan",
            ['status_penanganan' => 'Selesai']
        )->assertOk()
            ->assertJsonPath('data.status_penanganan', 'Selesai');

        $this->assertSame(
            $recordedEnd->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_akhir_penugasan')
        );
    }

    public function test_legacy_completion_without_active_period_does_not_create_fake_timestamps(): void
    {
        $petugas = $this->createUser('handling-legacy-completion-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas, ['status_penanganan' => 'Diproses']);

        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$report->id_laporan}/penanganan",
            ['status_penanganan' => 'Selesai']
        )->assertOk()
            ->assertJsonPath('data.status_penanganan', 'Selesai');

        $this->assertSame('Selesai', $report->fresh()->status_penanganan);
        $this->assertSame(0, DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->count());
    }

    public function test_legacy_reporter_message_payload_is_rejected_without_updating_activity_or_history(): void
    {
        $petugas = $this->createUser('handling-message-change-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas, [
            'status_penanganan' => 'Diproses',
            'pesan_pelapor' => 'Pesan awal.',
        ]);
        $previousActivity = now()->subMinutes(10);
        $this->createAssignmentPeriod($report, $petugas, $previousActivity);
        $history = $report->riwayat_status;

        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$report->id_laporan}/penanganan",
            ['pesan_pelapor' => 'Pesan baru yang tidak lagi didukung.']
        )->assertUnprocessable();

        $this->assertSame('Pesan awal.', $report->fresh()->pesan_pelapor);
        $this->assertSame($history, $report->fresh()->riwayat_status);
        $this->assertSame(
            $previousActivity->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_aktivitas_terakhir')
        );
    }

    public function test_failed_or_empty_handling_requests_do_not_create_periods(): void
    {
        $petugas = $this->createUser('handling-invalid-petugas@example.test', 'petugas');
        $otherPetugas = $this->createUser('handling-invalid-other@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas);
        $otherReport = $this->createReport($otherPetugas);

        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$report->id_laporan}/penanganan",
            []
        )->assertUnprocessable();

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$report->id_laporan}/penanganan",
            ['status_penanganan' => 'Selesai']
        )->assertUnprocessable();

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$otherReport->id_laporan}/penanganan",
            ['status_penanganan' => 'Diproses']
        )->assertNotFound();

        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
    }

    public function test_cancelled_report_save_does_not_create_a_legacy_period(): void
    {
        $petugas = $this->createUser('handling-save-failure-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas);

        Event::listen('eloquent.saving: '.Laporan::class, function (Laporan $model) use ($report): ?bool {
            if ($model->id_laporan === $report->id_laporan) {
                return false;
            }

            return null;
        });

        $this->withoutExceptionHandling();
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['status_penanganan' => 'Diproses']
            );
            $this->fail('A cancelled report save must abort handling and period recording.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Gagal menyimpan perubahan penanganan laporan.', $exception->getMessage());
        }

        $this->assertSame('Sedang Diproses', $report->fresh()->status_penanganan);
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
    }

    public function test_handling_start_timestamp_failure_rolls_back_status_update(): void
    {
        $petugas = $this->createUser('handling-period-failure-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas);
        $previousActivity = now()->subMinutes(5);
        $this->createAssignmentPeriod($report, $petugas, $previousActivity);

        DB::listen(function (QueryExecuted $query): void {
            $sql = strtolower(ltrim($query->sql));
            if (str_starts_with($sql, 'update')
                && str_contains($sql, 'masa_penugasan_petugas')) {
                throw new \RuntimeException('Simulated handling start timestamp update failure.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['status_penanganan' => 'Diproses']
            );
            $this->fail('A failed handling start timestamp update must abort the status transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Simulated handling start timestamp update failure.',
                $exception->getMessage()
            );
        }

        $this->assertSame('Sedang Diproses', $report->fresh()->status_penanganan);
        $this->assertNull(DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->value('waktu_mulai_penanganan'));
        $this->assertSame(
            $previousActivity->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_aktivitas_terakhir')
        );
    }

    public function test_completion_timestamp_failure_rolls_back_status_update(): void
    {
        $petugas = $this->createUser('handling-activity-failure-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas, ['status_penanganan' => 'Diproses']);
        $previousActivity = now()->subMinutes(5);
        $this->createAssignmentPeriod($report, $petugas, $previousActivity);

        DB::listen(function (QueryExecuted $query): void {
            $sql = strtolower(ltrim($query->sql));
            if (str_starts_with($sql, 'update')
                && str_contains($sql, 'masa_penugasan_petugas')) {
                throw new \RuntimeException('Simulated completion timestamp update failure.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['status_penanganan' => 'Selesai']
            );
            $this->fail('A failed completion timestamp update must abort the status transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Simulated completion timestamp update failure.',
                $exception->getMessage()
            );
        }

        $this->assertSame('Diproses', $report->fresh()->status_penanganan);
        $this->assertSame(
            $previousActivity->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_aktivitas_terakhir')
        );
        $this->assertNull(DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->value('waktu_akhir_penugasan'));
    }

    public function test_dashboard_keeps_activity_history_when_reports_are_completed_or_rejected(): void
    {
        $petugasSelesai = $this->createUser('dashboard-completed-petugas@example.test', 'petugas');
        $petugasDitolak = $this->createUser('dashboard-rejected-petugas@example.test', 'petugas');
        $tokenSelesai = $petugasSelesai->createToken('flutter-petugas')->plainTextToken;
        $tokenDitolak = $petugasDitolak->createToken('flutter-petugas')->plainTextToken;
        $completed = $this->createReport($petugasSelesai, ['status_penanganan' => 'Selesai']);
        $rejected = $this->createReport($petugasDitolak, ['status_penanganan' => 'Ditolak']);
        $this->createAssignmentPeriod($completed, $petugasSelesai, now()->subMinutes(2));
        $this->createAssignmentPeriod($rejected, $petugasDitolak, now()->subMinute());

        $this->withToken($tokenSelesai)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $completed->id_laporan)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dapat_diakses', true)
            ->assertJsonPath('data.laporan_terakhir_ditangani.status_penanganan', 'Selesai');

        $this->resetAuthGuard();
        $this->withToken($tokenDitolak)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $rejected->id_laporan)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dapat_diakses', false)
            ->assertJsonMissingPath('data.laporan_terakhir_ditangani.status_penanganan');
    }

    public function test_dashboard_returns_no_last_report_until_a_period_has_activity(): void
    {
        $petugas = $this->createUser('dashboard-no-start-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas);
        $this->createAssignmentPeriod($report, $petugas);

        $this->withToken($token)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani', null);
    }

    public function test_dashboard_uses_the_most_recent_activity_across_reports(): void
    {
        $petugas = $this->createUser('dashboard-latest-activity-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $olderReport = $this->createReport($petugas, ['status_penanganan' => 'Diproses']);
        $newerReport = $this->createReport($petugas, ['status_penanganan' => 'Diproses']);
        $firstActivity = now()->subMinutes(10);
        $secondActivity = now()->subMinutes(5);
        $this->createAssignmentPeriod($olderReport, $petugas, $firstActivity);
        $this->createAssignmentPeriod($newerReport, $petugas, $secondActivity);

        $this->withToken($token)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $newerReport->id_laporan);

        $latestActivity = $secondActivity->copy()->addMinute();
        Carbon::setTestNow($latestActivity);
        try {
            $this->resetAuthGuard();
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$olderReport->id_laporan}/penanganan",
                ['status_penanganan' => 'Selesai']
            )->assertOk();
        } finally {
            Carbon::setTestNow();
        }

        $this->resetAuthGuard();
        $this->withToken($token)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $olderReport->id_laporan);
    }

    public function test_dashboard_uses_period_id_as_a_deterministic_timestamp_tie_breaker(): void
    {
        $petugas = $this->createUser('dashboard-tie-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $firstReport = $this->createReport($petugas);
        $secondReport = $this->createReport($petugas);
        $sameActivity = now()->subMinute();
        $this->createAssignmentPeriod($firstReport, $petugas, $sameActivity);
        $this->createAssignmentPeriod($secondReport, $petugas, $sameActivity);

        $this->withToken($token)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $secondReport->id_laporan);
    }

    private function createAssignmentPeriod(
        Laporan $report,
        User $petugas,
        ?Carbon $waktuAktivitasTerakhir = null,
        ?Carbon $waktuAkhir = null,
        string $source = 'normal'
    ): int {
        $waktuMulai = $waktuAktivitasTerakhir !== null
            ? $waktuAktivitasTerakhir->copy()->subMinute()
            : now()->subMinute();

        return (int) DB::table('masa_penugasan_petugas')->insertGetId([
            'laporan_id' => $report->id_laporan,
            'petugas_id' => $petugas->id,
            'waktu_mulai_penugasan' => $waktuMulai,
            'waktu_akhir_penugasan' => $waktuAkhir,
            'waktu_aktivitas_terakhir' => $waktuAktivitasTerakhir,
            'sumber_pencatatan' => $source,
            'created_at' => $waktuMulai,
            'updated_at' => $waktuMulai,
        ]);
    }

    private function createUser(string $email, string $role = 'pengguna', bool $active = true): User
    {
        return User::create([
            'name' => 'Akun Uji',
            'email' => $email,
            'no_id_card' => $role === 'petugas' ? 'ID-'.$email : null,
            'role' => $role,
            'is_active' => $active,
            'password' => Hash::make('Password123!'),
            'email_verified_at' => $role === 'pengguna' ? now() : null,
        ]);
    }

    private function createReport(User $petugas, array $attributes = []): Laporan
    {
        $idPengguna = $attributes['id_pengguna']
            ?? $this->createUser('report-owner-'.uniqid().'@example.test')->id;

        return Laporan::create($attributes + [
            'nomor_laporan' => 'LAP-'.uniqid(),
            'id_pengguna' => $idPengguna,
            'kategori' => 'Kekerasan',
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugas->id,
        ]);
    }

    private function createInitialAssignmentNotification(
        User $recipient,
        int $reportId
    ): DatabaseNotification {
        $notification = new \App\Notifications\PenugasanAwalPetugasNotification(
            $reportId,
            'LAP-'.$reportId,
            now()->toIso8601String()
        );
        $notification->id = (string) Str::uuid();
        $recipient->notify($notification);

        return $recipient->notifications()->whereKey($notification->id)->firstOrFail();
    }

    private function insertNotificationWithEvent(User $recipient, string $event): string
    {
        $id = (string) Str::uuid();
        $now = now();

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'App\\Notifications\\OtherNotification',
            'notifiable_type' => $recipient->getMorphClass(),
            'notifiable_id' => $recipient->id,
            'data' => json_encode(['event' => $event]),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    private function resetAuthGuard(): void
    {
        $this->flushHeaders();
        Auth::forgetGuards();
    }
}
