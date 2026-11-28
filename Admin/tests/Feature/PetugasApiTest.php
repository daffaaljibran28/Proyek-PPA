<?php

namespace Tests\Feature;

use App\Models\Laporan;
use App\Models\User;
use App\Notifications\PengalihanPetugasNotification;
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
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'role', 'token']])
            ->assertJsonMissingPath('data.nik')
            ->assertJsonMissingPath('data.alamat')
            ->assertJsonMissingPath('data.tanggal_lahir')
            ->assertJsonMissingPath('data.no_id_card')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');
        $this->assertSame(
            ['id', 'name', 'email', 'role', 'token'],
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
            ->assertJsonPath('data.role', 'pengguna');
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
        $transferred = $this->createTransferredAssignmentNotification($petugas, 104, 'transferred');
        $otherEventId = $this->insertNotificationWithEvent($petugas, 'other_event');
        $otherPetugasNotification = $this->createInitialAssignmentNotification($otherPetugas, 103);
        $received = $this->createTransferredAssignmentNotification($otherPetugas, 103, 'received');

        $this->resetAuthGuard();
        $response = $this->withToken($token)
            ->getJson('/api/petugas/notifikasi?user_id='.$otherPetugas->id.'&recipient_id='.$otherPetugas->id)
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('pagination.per_page', 15)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.total', 3)
            ->assertJsonPath('pagination.last_page', 1)
            ->assertJsonPath('pagination.has_more', false);

        $items = $response->json('data');
        $this->assertCount(3, $items);
        $this->assertEqualsCanonicalizing(
            [$unread->id, $read->id, $transferred->id],
            array_column($items, 'id')
        );
        $this->assertNotContains($otherEventId, array_column($items, 'id'));
        $this->assertNotContains($otherPetugasNotification->id, array_column($items, 'id'));
        $this->assertNotContains($received->id, array_column($items, 'id'));
        foreach ($items as $item) {
            $this->assertSame(
                [
                    'id',
                    'event',
                    'report_id',
                    'report_number',
                    'assigned_at',
                    'transferred_at',
                    'recipient_context',
                    'read_at',
                    'created_at',
                ],
                array_keys($item)
            );
        }
        $itemsById = collect($items)->keyBy('id');
        $this->assertSame('initial_assignment', $itemsById[$unread->id]['event']);
        $this->assertSame('assignment_transferred', $itemsById[$transferred->id]['event']);
        $this->assertSame('transferred', $itemsById[$transferred->id]['recipient_context']);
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
            ->assertJsonPath('pagination.total', 2);
        $otherItems = $otherResponse->json('data');
        $this->assertEqualsCanonicalizing(
            [$otherPetugasNotification->id, $received->id],
            array_column($otherItems, 'id')
        );
        $receivedItem = collect($otherItems)->firstWhere('id', $received->id);
        $this->assertSame('assignment_transferred', $receivedItem['event']);
        $this->assertSame('received', $receivedItem['recipient_context']);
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

    public function test_petugas_unread_count_includes_own_unread_assignment_and_transfer_notifications(): void
    {
        $petugas = $this->createUser('notifications-count-owner@example.test', 'petugas');
        $otherPetugas = $this->createUser('notifications-count-other@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $this->createInitialAssignmentNotification($petugas, 201);
        $read = $this->createInitialAssignmentNotification($petugas, 202);
        $read->markAsRead();
        $this->createTransferredAssignmentNotification($petugas, 203, 'received');
        $this->insertNotificationWithEvent($petugas, 'other_event');
        $this->createTransferredAssignmentNotification($otherPetugas, 204, 'transferred');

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
        $transferred = $this->createTransferredAssignmentNotification($petugas, 303, 'transferred');
        $this->assertSame('assignment_transferred', $transferred->data['event']);
        $this->assertSame('transferred', $transferred->data['recipient_context']);
        $notifications = [
            $this->createInitialAssignmentNotification($petugas, 301),
            $this->createTransferredAssignmentNotification($petugas, 302, 'received'),
            $transferred,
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
        $notification = $this->createTransferredAssignmentNotification(
            $otherPetugas,
            401,
            'transferred'
        );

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

    public function test_petugas_only_sees_assigned_reports_and_internal_notes(): void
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
            ->assertJsonPath('data.0.id_laporan', $assigned->id_laporan);

        $this->resetAuthGuard();
        $this->withToken($token)->getJson("/api/petugas/laporan/{$assigned->id_laporan}")
            ->assertOk()
            ->assertJsonPath('data.catatan_admin', 'Catatan internal Admin.')
            ->assertJsonPath('data.catatan_petugas', 'Catatan internal Petugas.')
            ->assertJsonPath('data.pesan_pelapor', 'Pesan untuk Pelapor.')
            ->assertJsonMissingPath('data.id_pengguna')
            ->assertJsonMissingPath('data.assigned_petugas_id');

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

    public function test_petugas_appends_internal_notes_and_records_only_public_history(): void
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
            'catatan_petugas' => 'Catatan lanjutan internal.',
            'pesan_pelapor' => 'Petugas mulai menangani laporan Anda.',
            'assigned_petugas_id' => $attacker->id,
            'id_pengguna' => $attacker->id,
            'catatan_admin' => 'Catatan Admin palsu dari Petugas.',
            'nomor_laporan' => 'NOMOR-MANIPULASI',
        ])->assertOk()
            ->assertJsonPath('data.status_penanganan', 'Diproses')
            ->assertJsonPath('data.catatan_admin', 'Catatan Admin tetap internal.')
            ->assertJsonPath('data.pesan_pelapor', 'Petugas mulai menangani laporan Anda.')
            ->assertJsonMissingPath('data.assigned_petugas_id');

        $report->refresh();
        $this->assertStringContainsString('Catatan lama yang harus tetap ada.', $report->catatan_petugas);
        $this->assertStringContainsString('Catatan lanjutan internal.', $report->catatan_petugas);
        $this->assertSame($petugas->id, $report->assigned_petugas_id);
        $this->assertSame($pelapor->id, $report->id_pengguna);
        $this->assertSame('Catatan Admin tetap internal.', $report->catatan_admin);
        $this->assertNotSame('NOMOR-MANIPULASI', $report->nomor_laporan);
        $this->assertSame('Petugas mulai menangani laporan Anda.', $report->pesan_pelapor);
        $this->assertSame('Diproses', $report->riwayat_status[1]['status']);
        $this->assertSame('Petugas mulai menangani laporan Anda.', $report->riwayat_status[1]['pesan']);
        $this->assertArrayNotHasKey('catatan_petugas', $report->riwayat_status[1]);
        $period = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->first();
        $this->assertSame(
            1,
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->count()
        );
        $this->assertNotNull($period);
        $this->assertSame('legacy_rekonsiliasi', $period->sumber_pencatatan);
        $this->assertNotNull($period->waktu_aktivitas_terakhir);

        $this->resetAuthGuard();
        $response = $this->withToken($pelapor->createToken('flutter-app')->plainTextToken)
            ->getJson('/api/riwayat')
            ->assertOk()
            ->assertJsonPath('data.0.pesan_pelapor', 'Petugas mulai menangani laporan Anda.')
            ->assertJsonMissingPath('data.0.catatan_petugas')
            ->assertJsonMissingPath('data.0.catatan_admin')
            ->assertJsonMissingPath('data.0.assigned_petugas_id')
            ->assertJsonMissingPath('data.0.riwayat_status.0.catatan_internal');
        $response->assertDontSee('Catatan lama yang harus tetap ada.');
        $response->assertDontSee('Catatan lanjutan internal.');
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
            'catatan_petugas' => 'Catatan Petugas lain.',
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
        $this->withToken($token)->patchJson("/api/petugas/laporan/{$processing->id_laporan}/penanganan", [
            'catatan_petugas' => 'Tidak boleh menambah catatan setelah selesai.',
        ])->assertUnprocessable();

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson("/api/petugas/laporan/{$otherReport->id_laporan}/penanganan", [
            'status_penanganan' => 'Diproses',
            'catatan_petugas' => 'Pengambilalihan tidak diizinkan.',
            'assigned_petugas_id' => $petugas->id,
        ])->assertNotFound();

        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $otherReport->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $otherPetugas->id,
            'catatan_petugas' => 'Catatan Petugas lain.',
        ]);
    }

    public function test_internal_note_or_reporter_message_updates_activity_without_status_change(): void
    {
        $petugas = $this->createUser('handling-notes-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $noteReport = $this->createReport($petugas, ['status_penanganan' => 'Diproses']);
        $messageReport = $this->createReport($petugas);
        $this->createAssignmentPeriod($noteReport, $petugas);
        $this->createAssignmentPeriod($messageReport, $petugas);

        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$noteReport->id_laporan}/penanganan",
            ['catatan_petugas' => 'Catatan awal Petugas.']
        )->assertOk()
            ->assertJsonPath('data.status_penanganan', 'Diproses');

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$messageReport->id_laporan}/penanganan",
            ['pesan_pelapor' => 'Kami mulai menindaklanjuti laporan.']
        )->assertOk()
            ->assertJsonPath('data.status_penanganan', 'Sedang Diproses');

        $this->assertNotNull(DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $noteReport->id_laporan)
            ->value('waktu_aktivitas_terakhir'));
        $this->assertNotNull(DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $messageReport->id_laporan)
            ->value('waktu_aktivitas_terakhir'));
        $this->assertSame('Diproses', $noteReport->fresh()->status_penanganan);
        $this->assertSame('Sedang Diproses', $messageReport->fresh()->status_penanganan);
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
    }

    public function test_new_internal_note_with_repeated_text_updates_latest_activity_time(): void
    {
        $petugas = $this->createUser('handling-repeated-note-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas, ['status_penanganan' => 'Diproses']);
        $previousActivity = now()->subMinutes(10);
        $this->createAssignmentPeriod($report, $petugas, $previousActivity);
        $firstNoteAt = $previousActivity->copy()->addMinute();
        $secondNoteAt = $previousActivity->copy()->addMinutes(2);

        Carbon::setTestNow($firstNoteAt);
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['catatan_petugas' => 'Teks catatan yang sama.']
            )->assertOk();

            $this->resetAuthGuard();
            Carbon::setTestNow($secondNoteAt);
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['catatan_petugas' => 'Teks catatan yang sama.']
            )->assertOk();
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(
            $secondNoteAt->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_aktivitas_terakhir')
        );
        $this->assertSame(
            2,
            substr_count((string) $report->fresh()->catatan_petugas, 'Teks catatan yang sama.')
        );
    }

    public function test_unchanged_reporter_message_does_not_update_activity_but_changed_message_does(): void
    {
        $petugas = $this->createUser('handling-message-change-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas, [
            'status_penanganan' => 'Diproses',
            'pesan_pelapor' => 'Pesan awal.',
        ]);
        $previousActivity = now()->subMinutes(10);
        $this->createAssignmentPeriod($report, $petugas, $previousActivity);
        $sameMessageAt = $previousActivity->copy()->addMinute();
        $changedMessageAt = $previousActivity->copy()->addMinutes(2);

        Carbon::setTestNow($sameMessageAt);
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['pesan_pelapor' => ' Pesan awal. ']
            )->assertOk();

            $this->assertSame(
                $previousActivity->toDateTimeString(),
                DB::table('masa_penugasan_petugas')
                    ->where('laporan_id', $report->id_laporan)
                    ->value('waktu_aktivitas_terakhir')
            );

            $this->resetAuthGuard();
            Carbon::setTestNow($changedMessageAt);
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['pesan_pelapor' => 'Pesan yang berubah.']
            )->assertOk();

            $pesanPelaporSebelumInputKosong = $report->fresh()->pesan_pelapor;
            $this->resetAuthGuard();
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['pesan_pelapor' => '']
            )->assertUnprocessable();
            $this->assertSame(
                $pesanPelaporSebelumInputKosong,
                $report->fresh()->pesan_pelapor
            );

            $this->resetAuthGuard();
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['pesan_pelapor' => null]
            )->assertUnprocessable();
            $this->assertSame(
                $pesanPelaporSebelumInputKosong,
                $report->fresh()->pesan_pelapor
            );
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame('Pesan yang berubah.', $report->fresh()->pesan_pelapor);
        $this->assertSame(
            $changedMessageAt->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_aktivitas_terakhir')
        );
    }

    public function test_later_handling_actions_update_the_latest_activity_time(): void
    {
        $petugas = $this->createUser('handling-first-time-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas, ['status_penanganan' => 'Diproses']);
        $firstStart = now()->subMinutes(5);
        $this->createAssignmentPeriod($report, $petugas, $firstStart);

        Carbon::setTestNow($firstStart->copy()->addMinute());
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['catatan_petugas' => 'Catatan pertama.']
            )->assertOk();

            $this->resetAuthGuard();
            Carbon::setTestNow($firstStart->copy()->addMinutes(2));
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['pesan_pelapor' => 'Pembaruan lanjutan.']
            )->assertOk();
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(
            $firstStart->copy()->addMinutes(2)->toDateTimeString(),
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
            ['catatan_petugas' => '   ', 'pesan_pelapor' => '']
        )->assertUnprocessable();

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$report->id_laporan}/penanganan",
            ['status_penanganan' => 'Selesai']
        )->assertUnprocessable();

        $this->resetAuthGuard();
        $this->withToken($token)->patchJson(
            "/api/petugas/laporan/{$otherReport->id_laporan}/penanganan",
            ['catatan_petugas' => 'Tidak berwenang.']
        )->assertNotFound();

        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
    }

    public function test_cancelled_report_save_rolls_back_legacy_period_reconciliation(): void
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
                ['catatan_petugas' => 'Tidak boleh tersimpan.']
            );
            $this->fail('A cancelled report save must abort handling and period recording.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Gagal menyimpan perubahan penanganan laporan.', $exception->getMessage());
        }

        $this->assertNull($report->fresh()->catatan_petugas);
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
    }

    public function test_period_recording_failure_rolls_back_handling_update(): void
    {
        $petugas = $this->createUser('handling-period-failure-petugas@example.test', 'petugas');
        $token = $petugas->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugas);

        DB::listen(function (QueryExecuted $query): void {
            if (str_starts_with(strtolower($query->sql), 'insert')
                && str_contains($query->sql, 'masa_penugasan_petugas')) {
                throw new \RuntimeException('Simulated assignment period insert failure.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['catatan_petugas' => 'Harus rollback.']
            );
            $this->fail('A failed period insert must abort the handling transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated assignment period insert failure.', $exception->getMessage());
        }

        $this->assertNull($report->fresh()->catatan_petugas);
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
    }

    public function test_activity_timestamp_failure_rolls_back_handling_update(): void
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
                throw new \RuntimeException('Simulated activity timestamp update failure.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->withToken($token)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['catatan_petugas' => 'Perubahan harus rollback.']
            );
            $this->fail('A failed activity timestamp update must abort the handling transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Simulated activity timestamp update failure.',
                $exception->getMessage()
            );
        }

        $this->assertNull($report->fresh()->catatan_petugas);
        $this->assertSame(
            $previousActivity->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->value('waktu_aktivitas_terakhir')
        );
    }

    public function test_dashboard_keeps_activity_history_after_transfer_without_restoring_old_access(): void
    {
        Storage::fake('local');
        $admin = $this->createUser('dashboard-transfer-admin@example.test', 'admin');
        $petugasA = $this->createUser('dashboard-transfer-a@example.test', 'petugas');
        $petugasB = $this->createUser('dashboard-transfer-b@example.test', 'petugas');
        $tokenA = $petugasA->createToken('flutter-petugas')->plainTextToken;
        $tokenB = $petugasB->createToken('flutter-petugas')->plainTextToken;
        $startedAt = now()->subMinutes(10);
        $startedReport = $this->createReport($petugasA, [
            'status_penanganan' => 'Diproses',
        ]);
        $startedReport->bukti_lampiran = 'laporan/'.$startedReport->id_laporan.'/bukti.jpg';
        $startedReport->save();
        Storage::disk('local')->put($startedReport->bukti_lampiran, 'bukti');
        $this->createAssignmentPeriod($startedReport, $petugasA, $startedAt);

        $this->actingAs($admin)->post(
            route('laporan.transfer-petugas', $startedReport->id_laporan),
            ['assigned_petugas_id' => $petugasB->id]
        )->assertSessionHas('success');

        $periodsAfterTransfer = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $startedReport->id_laporan)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $periodsAfterTransfer);
        $this->assertSame(
            $startedAt->toDateTimeString(),
            $periodsAfterTransfer[0]->waktu_aktivitas_terakhir
        );
        $this->assertNotNull($periodsAfterTransfer[0]->waktu_akhir_penugasan);
        $this->assertNull($periodsAfterTransfer[1]->waktu_aktivitas_terakhir);

        $notificationLama = $petugasA->notifications()->firstOrFail();
        $notificationBaru = $petugasB->notifications()->firstOrFail();
        $this->assertNotSame($notificationLama->id, $notificationBaru->id);
        $this->assertSame('assignment_transferred', $notificationLama->data['event']);
        $this->assertSame('transferred', $notificationLama->data['recipient_context']);
        $this->assertSame('assignment_transferred', $notificationBaru->data['event']);
        $this->assertSame('received', $notificationBaru->data['recipient_context']);
        $this->assertSame($startedReport->id_laporan, $notificationLama->data['report_id']);
        $this->assertSame($startedReport->id_laporan, $notificationBaru->data['report_id']);

        $this->resetAuthGuard();
        $this->withToken($tokenA)->getJson('/api/petugas/notifikasi')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.event', 'assignment_transferred')
            ->assertJsonPath('data.0.recipient_context', 'transferred')
            ->assertJsonPath('data.0.report_id', $startedReport->id_laporan);
        $this->resetAuthGuard();
        $this->withToken($tokenB)->getJson('/api/petugas/notifikasi')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.event', 'assignment_transferred')
            ->assertJsonPath('data.0.recipient_context', 'received')
            ->assertJsonPath('data.0.report_id', $startedReport->id_laporan);

        $unstartedReport = $this->createReport($petugasA);
        $this->createAssignmentPeriod($unstartedReport, $petugasA);

        $this->resetAuthGuard();
        $this->withToken($tokenA)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $startedReport->id_laporan)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dialihkan', true)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dapat_diakses', false)
            ->assertJsonMissingPath('data.laporan_terakhir_ditangani.status_penanganan');

        $this->resetAuthGuard();
        $this->withToken($tokenB)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani', null);

        $this->resetAuthGuard();
        $this->withToken($tokenA)->getJson("/api/petugas/laporan/{$startedReport->id_laporan}")
            ->assertNotFound();
        $this->resetAuthGuard();
        $this->withToken($tokenA)->getJson(
            "/api/petugas/laporan/{$startedReport->id_laporan}/bukti/0"
        )->assertNotFound();

        $this->resetAuthGuard();
        $this->withToken($tokenB)->patchJson(
            "/api/petugas/laporan/{$startedReport->id_laporan}/penanganan",
            ['catatan_petugas' => 'Petugas baru mulai menangani.']
        )->assertOk();

        $this->assertNotNull(DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $startedReport->id_laporan)
            ->where('petugas_id', $petugasB->id)
            ->value('waktu_aktivitas_terakhir'));
        $this->assertSame(
            $startedAt->toDateTimeString(),
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $startedReport->id_laporan)
                ->where('petugas_id', $petugasA->id)
                ->value('waktu_aktivitas_terakhir')
        );

        $this->resetAuthGuard();
        $this->withToken($tokenB)->patchJson(
            "/api/petugas/laporan/{$startedReport->id_laporan}/penanganan",
            ['status_penanganan' => 'Selesai']
        )->assertOk();

        $this->resetAuthGuard();
        $this->withToken($tokenA)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $startedReport->id_laporan)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dialihkan', true)
            ->assertJsonMissingPath('data.laporan_terakhir_ditangani.status_penanganan');

        $this->resetAuthGuard();
        $this->withToken($tokenA)->patchJson(
            "/api/petugas/laporan/{$unstartedReport->id_laporan}/penanganan",
            ['catatan_petugas' => 'Mulai laporan baru.']
        )->assertOk();

        $this->resetAuthGuard();
        $this->withToken($tokenA)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $unstartedReport->id_laporan)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dialihkan', false)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dapat_diakses', true);
        $this->resetAuthGuard();
        $this->withToken($tokenB)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $startedReport->id_laporan)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dialihkan', false)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dapat_diakses', true)
            ->assertJsonPath('data.laporan_terakhir_ditangani.status_penanganan', 'Selesai');
        $this->resetAuthGuard();
        $this->withToken($tokenB)->getJson("/api/petugas/laporan/{$startedReport->id_laporan}")
            ->assertOk();
        $this->resetAuthGuard();
        $this->withToken($tokenB)->get("/api/petugas/laporan/{$startedReport->id_laporan}/bukti/0")
            ->assertOk();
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
            ->assertJsonPath('data.laporan_terakhir_ditangani.dialihkan', false)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dapat_diakses', true)
            ->assertJsonPath('data.laporan_terakhir_ditangani.status_penanganan', 'Selesai');

        $this->resetAuthGuard();
        $this->withToken($tokenDitolak)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $rejected->id_laporan)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dialihkan', false)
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
                ['catatan_petugas' => 'Aktivitas yang paling baru.']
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

    public function test_a_to_b_to_a_keeps_activity_separate_per_assignment_period(): void
    {
        $admin = $this->createUser('period-cycle-admin@example.test', 'admin');
        $petugasA = $this->createUser('period-cycle-a@example.test', 'petugas');
        $petugasB = $this->createUser('period-cycle-b@example.test', 'petugas');
        $tokenA = $petugasA->createToken('flutter-petugas')->plainTextToken;
        $tokenB = $petugasB->createToken('flutter-petugas')->plainTextToken;
        $report = $this->createReport($petugasA, ['status_penanganan' => 'Diproses']);
        $this->createAssignmentPeriod($report, $petugasA);
        $firstActivity = now()->addMinute();
        $secondActivity = $firstActivity->copy()->addMinutes(2);
        $thirdActivity = $firstActivity->copy()->addMinutes(4);
        $fourthActivity = $firstActivity->copy()->addMinutes(6);
        $fifthActivity = $firstActivity->copy()->addMinutes(8);

        Carbon::setTestNow($firstActivity);
        try {
            $this->withToken($tokenA)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['catatan_petugas' => 'Aktivitas masa A pertama.']
            )->assertOk();

            $this->resetAuthGuard();
            Carbon::setTestNow($secondActivity);
            $this->actingAs($admin)->post(
                route('laporan.transfer-petugas', $report->id_laporan),
                ['assigned_petugas_id' => $petugasB->id]
            )->assertSessionHas('success');

            $this->resetAuthGuard();
            Carbon::setTestNow($thirdActivity);
            $this->withToken($tokenB)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['catatan_petugas' => 'Aktivitas masa B.']
            )->assertOk();

            $this->resetAuthGuard();
            Carbon::setTestNow($fourthActivity);
            $this->actingAs($admin)->post(
                route('laporan.transfer-petugas', $report->id_laporan),
                ['assigned_petugas_id' => $petugasA->id]
            )->assertSessionHas('success');

            $periodsAfterReturn = DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->orderBy('id')
                ->get();
            $this->assertCount(3, $periodsAfterReturn);
            $this->assertNull($periodsAfterReturn[2]->waktu_aktivitas_terakhir);

            $this->resetAuthGuard();
            Carbon::setTestNow($fifthActivity);
            $this->withToken($tokenA)->patchJson(
                "/api/petugas/laporan/{$report->id_laporan}/penanganan",
                ['catatan_petugas' => 'Aktivitas masa A ketiga.']
            )->assertOk();
        } finally {
            Carbon::setTestNow();
        }

        $periods = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->orderBy('id')
            ->get();
        $this->assertSame(
            [(int) $petugasA->id, (int) $petugasB->id, (int) $petugasA->id],
            $periods->pluck('petugas_id')->map(fn ($id): int => (int) $id)->all()
        );
        $this->assertSame(
            $firstActivity->toDateTimeString(),
            $periods[0]->waktu_aktivitas_terakhir
        );
        $this->assertSame(
            $thirdActivity->toDateTimeString(),
            $periods[1]->waktu_aktivitas_terakhir
        );
        $this->assertSame(
            $fifthActivity->toDateTimeString(),
            $periods[2]->waktu_aktivitas_terakhir
        );

        $this->withToken($tokenA)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $report->id_laporan)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dialihkan', false)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dapat_diakses', true);

        $this->resetAuthGuard();
        $this->withToken($tokenB)->getJson('/api/petugas/dashboard')
            ->assertOk()
            ->assertJsonPath('data.laporan_terakhir_ditangani.id_laporan', $report->id_laporan)
            ->assertJsonPath('data.laporan_terakhir_ditangani.dialihkan', true)
            ->assertJsonMissingPath('data.laporan_terakhir_ditangani.status_penanganan');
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

    private function createTransferredAssignmentNotification(
        User $recipient,
        int $reportId,
        string $recipientContext
    ): DatabaseNotification {
        $notification = new PengalihanPetugasNotification(
            $reportId,
            'LAP-'.$reportId,
            now()->toIso8601String(),
            $recipientContext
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
