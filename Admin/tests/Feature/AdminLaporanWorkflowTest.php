<?php

namespace Tests\Feature;

use App\Models\Laporan;
use App\Models\User;
use App\Notifications\PengalihanPetugasNotification;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminLaporanWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_verification_assigns_active_petugas_and_appends_status_history(): void
    {
        $admin = $this->createUser('workflow-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-owner@example.test');
        $petugas = $this->createUser('workflow-petugas@example.test', 'petugas');
        $petugasLain = $this->createUser('workflow-other-petugas@example.test', 'petugas');
        $history = $this->initialHistory();
        $report = $this->createReport($pelapor, [
            'riwayat_status' => $history,
            'catatan_admin' => 'Catatan lama.',
            'nama_pelapor' => 'Data pribadi tidak boleh disertakan.',
            'kronologi' => 'Kronologi rahasia.',
            'bukti_lampiran' => 'laporan/private/bukti.jpg',
            'catatan_petugas' => 'Catatan Petugas rahasia.',
            'pesan_pelapor' => 'Pesan Pelapor rahasia.',
        ]);

        $response = $this->actingAs($admin)->put(route('laporan.update-status', $report->id_laporan), [
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugas->id,
            'pesan_pelapor' => 'Laporan telah diverifikasi.',
        ]);

        $response->assertRedirect('/laporan')
            ->assertSessionHas('success');
        $updated = $report->fresh();
        $this->assertSame('Sedang Diproses', $updated->status_penanganan);
        $this->assertSame($petugas->id, $updated->assigned_petugas_id);
        $this->assertSame('Catatan lama.', $updated->catatan_admin);
        $this->assertCount(2, $updated->riwayat_status);
        $this->assertSame($history[0], $updated->riwayat_status[0]);
        $this->assertSame([
            'status' => 'Sedang Diproses',
            'pesan' => 'Laporan telah diverifikasi.',
            'oleh' => $admin->name,
        ], array_intersect_key($updated->riwayat_status[1], array_flip(['status', 'pesan', 'oleh'])));
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugas->id,
            'catatan_admin' => 'Catatan lama.',
            'pesan_pelapor' => 'Laporan telah diverifikasi.',
        ]);

        $this->assertSame(
            1,
            DB::table('riwayat_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->count()
        );
        $riwayatPenugasan = DB::table('riwayat_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->first();
        $this->assertNull($riwayatPenugasan->petugas_lama_id);
        $this->assertEquals($petugas->id, $riwayatPenugasan->petugas_baru_id);
        $this->assertEquals($admin->id, $riwayatPenugasan->admin_id);
        $this->assertSame('penugasan_awal', $riwayatPenugasan->jenis_tindakan);
        $masaPenugasan = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->first();
        $this->assertNotNull($masaPenugasan);
        $this->assertSame('normal', $masaPenugasan->sumber_pencatatan);
        $this->assertEquals($petugas->id, $masaPenugasan->petugas_id);
        $this->assertNull($masaPenugasan->waktu_aktivitas_terakhir);
        $this->assertNull($masaPenugasan->waktu_akhir_penugasan);

        $this->assertSame(1, $petugas->notifications()->count());
        $this->assertSame(0, $petugasLain->notifications()->count());
        $notifikasi = $petugas->notifications()->first();
        $this->assertNotNull($notifikasi);
        $this->assertSame(
            ['event', 'report_id', 'report_number', 'assigned_at'],
            array_keys($notifikasi->data)
        );
        $this->assertSame('initial_assignment', $notifikasi->data['event']);
        $this->assertEquals($report->id_laporan, $notifikasi->data['report_id']);
        $this->assertSame($report->nomor_laporan, $notifikasi->data['report_number']);
        $this->assertTrue(is_string($notifikasi->data['assigned_at']));
        $this->assertNotFalse(strtotime($notifikasi->data['assigned_at']));

        $this->actingAs($admin)->put(
            route('laporan.update-status', $report->id_laporan),
            [
                'status_penanganan' => 'Sedang Diproses',
                'assigned_petugas_id' => $petugas->id,
            ]
        )->assertRedirect('/laporan');
        $this->assertSame(1, $petugas->notifications()->count());
        $this->assertSame(
            1,
            DB::table('riwayat_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->count()
        );
        $this->assertSame(
            1,
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->count()
        );
        $this->assertCount(2, $report->fresh()->riwayat_status);
    }

    public function test_verifying_a_legacy_report_with_its_existing_petugas_reconciles_one_period(): void
    {
        $admin = $this->createUser('workflow-existing-assignment-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-existing-assignment-owner@example.test');
        $petugas = $this->createUser('workflow-existing-assignment-petugas@example.test', 'petugas');
        $report = $this->createReport($pelapor, [
            'assigned_petugas_id' => $petugas->id,
        ]);

        $this->actingAs($admin)->put(route('laporan.update-status', $report->id_laporan), [
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugas->id,
        ])->assertRedirect('/laporan')
            ->assertSessionHas('success');

        $period = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->first();
        $this->assertNotNull($period);
        $this->assertSame('legacy_rekonsiliasi', $period->sumber_pencatatan);
        $this->assertEquals($petugas->id, $period->petugas_id);
        $this->assertNotEmpty($period->waktu_mulai_penugasan);
        $this->assertNull($period->waktu_aktivitas_terakhir);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->count());
    }

    public function test_verification_requires_an_active_petugas_and_leaves_report_unchanged_on_failure(): void
    {
        $admin = $this->createUser('workflow-validation-admin@example.test', 'admin');
        $inactivePetugas = $this->createUser('workflow-inactive-petugas@example.test', 'petugas', false);
        $nonPetugas = $this->createUser('workflow-non-petugas@example.test');

        foreach ([
            ['email' => null, 'id' => null],
            ['email' => $inactivePetugas->email, 'id' => $inactivePetugas->id],
            ['email' => $nonPetugas->email, 'id' => $nonPetugas->id],
        ] as $case) {
            $pelapor = $this->createUser('workflow-failed-owner-'.uniqid().'@example.test');
            $history = $this->initialHistory();
            $report = $this->createReport($pelapor, ['riwayat_status' => $history]);
            $payload = ['status_penanganan' => 'Sedang Diproses'];
            if ($case['id'] !== null) {
                $payload['assigned_petugas_id'] = $case['id'];
            }

            $response = $this->actingAs($admin)
                ->from(route('laporan.show', $report->id_laporan))
                ->put(route('laporan.update-status', $report->id_laporan), $payload);

            $response->assertRedirect(route('laporan.show', $report->id_laporan))
                ->assertSessionHasErrors('assigned_petugas_id');
            $this->assertDatabaseHas('laporan', [
                'id_laporan' => $report->id_laporan,
                'status_penanganan' => 'Menunggu Verifikasi',
                'assigned_petugas_id' => null,
            ]);
            $this->assertSame($history, $report->fresh()->riwayat_status);
        }

        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_rejection_does_not_require_petugas_or_remove_existing_assignment(): void
    {
        $admin = $this->createUser('workflow-rejection-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-rejection-owner@example.test');
        $petugas = $this->createUser('workflow-rejection-petugas@example.test', 'petugas');
        $history = $this->initialHistory();
        $report = $this->createReport($pelapor, [
            'assigned_petugas_id' => $petugas->id,
            'riwayat_status' => $history,
        ]);

        $response = $this->actingAs($admin)->put(route('laporan.update-status', $report->id_laporan), [
            'status_penanganan' => 'Ditolak',
            'pesan_pelapor' => 'Laporan tidak dapat diverifikasi.',
        ]);

        $response->assertRedirect('/laporan')
            ->assertSessionHas('success');
        $updated = $report->fresh();
        $this->assertSame('Ditolak', $updated->status_penanganan);
        $this->assertSame($petugas->id, $updated->assigned_petugas_id);
        $this->assertCount(2, $updated->riwayat_status);
        $this->assertSame($history[0], $updated->riwayat_status[0]);
        $this->assertSame('Ditolak', $updated->riwayat_status[1]['status']);
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Ditolak',
            'assigned_petugas_id' => $petugas->id,
            'pesan_pelapor' => 'Laporan tidak dapat diverifikasi.',
        ]);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_admin_can_assign_an_unassigned_legacy_report_without_changing_status_or_history(): void
    {
        $admin = $this->createUser('workflow-legacy-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-legacy-owner@example.test');
        $petugas = $this->createUser('workflow-legacy-petugas@example.test', 'petugas');
        $petugasLain = $this->createUser('workflow-legacy-other-petugas@example.test', 'petugas');
        $history = $this->initialHistory();
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Sedang Diproses',
            'riwayat_status' => $history,
        ]);

        $response = $this->actingAs($admin)->patch(
            route('laporan.assign-petugas', $report->id_laporan),
            ['assigned_petugas_id' => $petugas->id]
        );

        $response->assertRedirect(route('laporan.show', $report->id_laporan))
            ->assertSessionHas('success');
        $updated = $report->fresh();
        $this->assertSame('Sedang Diproses', $updated->status_penanganan);
        $this->assertSame($petugas->id, $updated->assigned_petugas_id);
        $this->assertSame($history, $updated->riwayat_status);
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugas->id,
        ]);
        $this->assertSame(
            1,
            DB::table('riwayat_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->count()
        );
        $riwayatPenugasan = DB::table('riwayat_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->first();
        $this->assertNull($riwayatPenugasan->petugas_lama_id);
        $this->assertEquals($petugas->id, $riwayatPenugasan->petugas_baru_id);
        $this->assertEquals($admin->id, $riwayatPenugasan->admin_id);
        $this->assertSame('penugasan_awal', $riwayatPenugasan->jenis_tindakan);
        $masaPenugasan = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->first();
        $this->assertNotNull($masaPenugasan);
        $this->assertSame('normal', $masaPenugasan->sumber_pencatatan);
        $this->assertEquals($petugas->id, $masaPenugasan->petugas_id);
        $this->assertNull($masaPenugasan->waktu_aktivitas_terakhir);
        $this->assertNull($masaPenugasan->waktu_akhir_penugasan);
        $this->assertSame(1, $petugas->notifications()->count());
        $this->assertSame(0, $petugasLain->notifications()->count());

        $this->actingAs($admin)->patch(
            route('laporan.assign-petugas', $report->id_laporan),
            ['assigned_petugas_id' => $petugas->id]
        )->assertSessionHas('error');
        $this->assertSame(1, $petugas->notifications()->count());
        $this->assertSame(
            1,
            DB::table('riwayat_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->count()
        );
        $this->assertSame(
            1,
            DB::table('masa_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->count()
        );

        $this->get(route('laporan.show', $report->id_laporan))
            ->assertOk()
            ->assertSee($petugas->name);
        $this->get(route('laporan.index'))
            ->assertOk()
            ->assertSee($petugas->name);
    }

    public function test_failed_assignment_history_insert_rolls_back_assignment_and_notification(): void
    {
        $admin = $this->createUser('workflow-history-failure-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-history-failure-owner@example.test');
        $petugas = $this->createUser('workflow-history-failure-petugas@example.test', 'petugas');
        $history = $this->initialHistory();
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Sedang Diproses',
            'riwayat_status' => $history,
        ]);

        DB::listen(function (QueryExecuted $query): void {
            if (str_starts_with(strtolower($query->sql), 'insert')
                && str_contains($query->sql, 'riwayat_penugasan_petugas')) {
                throw new \RuntimeException('Simulated assignment history insert failure.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->patch(
                route('laporan.assign-petugas', $report->id_laporan),
                ['assigned_petugas_id' => $petugas->id]
            );
            $this->fail('The failed history insert should abort the assignment transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Simulated assignment history insert failure.',
                $exception->getMessage()
            );
        }

        $updated = $report->fresh();
        $this->assertSame('Sedang Diproses', $updated->status_penanganan);
        $this->assertNull($updated->assigned_petugas_id);
        $this->assertSame($history, $updated->riwayat_status);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_failed_notification_dispatch_rolls_back_assignment_and_history(): void
    {
        $admin = $this->createUser('workflow-notification-failure-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-notification-failure-owner@example.test');
        $petugas = $this->createUser('workflow-notification-failure-petugas@example.test', 'petugas');
        $history = $this->initialHistory();
        $report = $this->createReport($pelapor, ['riwayat_status' => $history]);

        Event::listen(NotificationSending::class, function (NotificationSending $event): void {
            if ($event->notification instanceof \App\Notifications\PenugasanAwalPetugasNotification) {
                throw new \RuntimeException('Simulated notification dispatch failure.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->put(
                route('laporan.update-status', $report->id_laporan),
                [
                    'status_penanganan' => 'Sedang Diproses',
                    'assigned_petugas_id' => $petugas->id,
                ]
            );
            $this->fail('The failed notification should abort the assignment transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Simulated notification dispatch failure.',
                $exception->getMessage()
            );
        }

        $updated = $report->fresh();
        $this->assertSame('Menunggu Verifikasi', $updated->status_penanganan);
        $this->assertNull($updated->assigned_petugas_id);
        $this->assertSame($history, $updated->riwayat_status);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_cancelled_notification_sending_rolls_back_assignment_and_history(): void
    {
        $admin = $this->createUser('workflow-notification-cancel-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-notification-cancel-owner@example.test');
        $petugas = $this->createUser('workflow-notification-cancel-petugas@example.test', 'petugas');
        $history = $this->initialHistory();
        $report = $this->createReport($pelapor, ['riwayat_status' => $history]);

        Event::listen(NotificationSending::class, function (NotificationSending $event): ?bool {
            if ($event->notification instanceof \App\Notifications\PenugasanAwalPetugasNotification) {
                return false;
            }

            return null;
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->put(
                route('laporan.update-status', $report->id_laporan),
                [
                    'status_penanganan' => 'Sedang Diproses',
                    'assigned_petugas_id' => $petugas->id,
                ]
            );
            $this->fail('A cancelled notification must abort the assignment transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Notifikasi penugasan Petugas tidak tersimpan.',
                $exception->getMessage()
            );
        }

        $updated = $report->fresh();
        $this->assertSame('Menunggu Verifikasi', $updated->status_penanganan);
        $this->assertNull($updated->assigned_petugas_id);
        $this->assertSame($history, $updated->riwayat_status);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_cancelled_report_save_rolls_back_both_assignment_paths(): void
    {
        $admin = $this->createUser('workflow-save-cancel-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-save-cancel-owner@example.test');
        $petugas = $this->createUser('workflow-save-cancel-petugas@example.test', 'petugas');
        $history = $this->initialHistory();
        $verificationReport = $this->createReport($pelapor, ['riwayat_status' => $history]);
        $legacyReport = $this->createReport($pelapor, [
            'status_penanganan' => 'Sedang Diproses',
            'riwayat_status' => $history,
        ]);
        $reportIds = [$verificationReport->id_laporan, $legacyReport->id_laporan];

        Event::listen('eloquent.saving: '.Laporan::class, function (Laporan $laporan) use ($reportIds): ?bool {
            if (in_array($laporan->id_laporan, $reportIds)
                && $laporan->isDirty('assigned_petugas_id')) {
                return false;
            }

            return null;
        });

        $cases = [
            [
                'report' => $verificationReport,
                'method' => 'put',
                'route' => route('laporan.update-status', $verificationReport->id_laporan),
                'payload' => [
                    'status_penanganan' => 'Sedang Diproses',
                    'assigned_petugas_id' => $petugas->id,
                ],
            ],
            [
                'report' => $legacyReport,
                'method' => 'patch',
                'route' => route('laporan.assign-petugas', $legacyReport->id_laporan),
                'payload' => ['assigned_petugas_id' => $petugas->id],
            ],
        ];

        $this->withoutExceptionHandling();
        foreach ($cases as $case) {
            try {
                $this->actingAs($admin)->{$case['method']}($case['route'], $case['payload']);
                $this->fail('A cancelled report save must abort the assignment transaction.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Gagal menyimpan perubahan laporan sebelum penugasan.',
                    $exception->getMessage()
                );
            }
        }

        $this->assertSame('Menunggu Verifikasi', $verificationReport->fresh()->status_penanganan);
        $this->assertNull($verificationReport->fresh()->assigned_petugas_id);
        $this->assertSame($history, $verificationReport->fresh()->riwayat_status);
        $this->assertSame('Sedang Diproses', $legacyReport->fresh()->status_penanganan);
        $this->assertNull($legacyReport->fresh()->assigned_petugas_id);
        $this->assertSame($history, $legacyReport->fresh()->riwayat_status);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_admin_report_details_show_notes_and_public_message_separately_for_every_status(): void
    {
        $admin = $this->createUser('workflow-notes-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-notes-owner@example.test');

        foreach ([
            'Menunggu Verifikasi',
            'Sedang Diproses',
            'Diproses',
            'Selesai',
            'Ditolak',
        ] as $index => $status) {
            $adminNote = 'Internal admin untuk status '.$index.'.';
            $petugasNote = 'Internal petugas untuk status '.$index.'.';
            $publicMessage = 'Pesan publik untuk status '.$index.'.';
            $report = $this->createReport($pelapor, [
                'status_penanganan' => $status,
                'catatan_admin' => $adminNote,
                'catatan_petugas' => $petugasNote,
                'pesan_pelapor' => $publicMessage,
            ]);

            $this->actingAs($admin)
                ->get(route('laporan.show', $report->id_laporan))
                ->assertOk()
                ->assertSeeInOrder([
                    'id="catatan-admin-heading"',
                    'Catatan internal Admin',
                    $adminNote,
                    'id="catatan-petugas-heading"',
                    'Catatan internal Petugas',
                    $petugasNote,
                    'id="pesan-pelapor-heading"',
                    'Pesan untuk Pelapor',
                    $publicMessage,
                ], false);
        }
    }

    public function test_legacy_assignment_rejects_wrong_status_existing_assignment_and_inactive_petugas(): void
    {
        $admin = $this->createUser('workflow-legacy-reject-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-legacy-reject-owner@example.test');
        $petugas = $this->createUser('workflow-legacy-reject-petugas@example.test', 'petugas');
        $inactivePetugas = $this->createUser('workflow-legacy-reject-inactive@example.test', 'petugas', false);
        $waiting = $this->createReport($pelapor);
        $alreadyAssigned = $this->createReport($pelapor, [
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugas->id,
        ]);
        $unassigned = $this->createReport($pelapor, ['status_penanganan' => 'Sedang Diproses']);
        $historyWaiting = $waiting->riwayat_status;
        $historyAssigned = $alreadyAssigned->riwayat_status;
        $historyUnassigned = $unassigned->riwayat_status;

        foreach ([
            [$waiting, $petugas->id, 'error'],
            [$alreadyAssigned, $inactivePetugas->id, 'validation'],
            [$alreadyAssigned, $petugas->id, 'error'],
        ] as [$report, $petugasId, $failureType]) {
            $response = $this->actingAs($admin)
                ->from(route('laporan.show', $report->id_laporan))
                ->patch(route('laporan.assign-petugas', $report->id_laporan), [
                    'assigned_petugas_id' => $petugasId,
                ]);
            $response->assertRedirect(route('laporan.show', $report->id_laporan));
            if ($failureType === 'validation') {
                $response->assertSessionHasErrors('assigned_petugas_id');
            } else {
                $response->assertSessionHas('error');
            }
        }

        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $waiting->id_laporan,
            'status_penanganan' => 'Menunggu Verifikasi',
            'assigned_petugas_id' => null,
        ]);
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $alreadyAssigned->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugas->id,
        ]);
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $unassigned->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => null,
        ]);
        $this->assertSame($historyWaiting, $waiting->fresh()->riwayat_status);
        $this->assertSame($historyAssigned, $alreadyAssigned->fresh()->riwayat_status);
        $this->assertSame($historyUnassigned, $unassigned->fresh()->riwayat_status);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_admin_cannot_assign_legacy_report_to_inactive_or_non_petugas_accounts(): void
    {
        $admin = $this->createUser('workflow-invalid-target-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-invalid-target-owner@example.test');
        $inactivePetugas = $this->createUser('workflow-invalid-target-inactive@example.test', 'petugas', false);
        $pengguna = $this->createUser('workflow-invalid-target-user@example.test');
        $otherAdmin = $this->createUser('workflow-invalid-target-other-admin@example.test', 'admin');
        $targets = [$inactivePetugas, $pengguna, $otherAdmin];

        foreach ($targets as $target) {
            $history = $this->initialHistory();
            $report = $this->createReport($pelapor, [
                'status_penanganan' => 'Sedang Diproses',
                'riwayat_status' => $history,
            ]);

            $this->actingAs($admin)
                ->from(route('laporan.show', $report->id_laporan))
                ->patch(route('laporan.assign-petugas', $report->id_laporan), [
                    'assigned_petugas_id' => $target->id,
                    'status_penanganan' => 'Selesai',
                    'id_pengguna' => $target->id,
                ])
                ->assertRedirect(route('laporan.show', $report->id_laporan))
                ->assertSessionHasErrors('assigned_petugas_id');

            $this->assertDatabaseHas('laporan', [
                'id_laporan' => $report->id_laporan,
                'status_penanganan' => 'Sedang Diproses',
                'assigned_petugas_id' => null,
                'id_pengguna' => $pelapor->id,
            ]);
            $this->assertSame($history, $report->fresh()->riwayat_status);
        }
    }

    public function test_admin_cannot_set_petugas_owned_statuses_and_report_data_remains_unchanged(): void
    {
        $admin = $this->createUser('workflow-transition-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-transition-owner@example.test');
        $petugas = $this->createUser('workflow-transition-petugas@example.test', 'petugas');

        foreach (['Diproses', 'Selesai'] as $status) {
            $history = $this->initialHistory();
            $report = $this->createReport($pelapor, [
                'assigned_petugas_id' => $petugas->id,
                'riwayat_status' => $history,
            ]);
            $response = $this->actingAs($admin)
                ->from(route('laporan.show', $report->id_laporan))
                ->put(route('laporan.update-status', $report->id_laporan), [
                    'status_penanganan' => $status,
                    'pesan_pelapor' => 'Pesan tidak boleh ikut tersimpan.',
                ]);

            $response->assertRedirect(route('laporan.show', $report->id_laporan))
                ->assertSessionHasErrors('status_penanganan');
            $this->assertDatabaseHas('laporan', [
                'id_laporan' => $report->id_laporan,
                'status_penanganan' => 'Menunggu Verifikasi',
                'assigned_petugas_id' => $petugas->id,
                'pesan_pelapor' => null,
            ]);
            $this->assertSame($history, $report->fresh()->riwayat_status);
        }
    }

    public function test_non_admin_cannot_assign_legacy_report(): void
    {
        $pengguna = $this->createUser('workflow-unauthorized-owner@example.test');
        $petugas = $this->createUser('workflow-unauthorized-petugas@example.test', 'petugas');
        $report = $this->createReport($pengguna, ['status_penanganan' => 'Sedang Diproses']);
        $history = $report->riwayat_status;

        $response = $this->actingAs($pengguna)->patch(
            route('laporan.assign-petugas', $report->id_laporan),
            ['assigned_petugas_id' => $petugas->id]
        );

        $response->assertRedirect(route('pelapor.home'));
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => null,
        ]);
        $this->assertSame($history, $report->fresh()->riwayat_status);
    }

    public function test_admin_can_transfer_report_in_sedang_diproses_without_changing_status_or_status_history(): void
    {
        $admin = $this->createUser('workflow-transfer-sedang-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-transfer-sedang-owner@example.test');
        $petugasLama = $this->createUser('workflow-transfer-sedang-old@example.test', 'petugas');
        $petugasBaru = $this->createUser('workflow-transfer-sedang-new@example.test', 'petugas');
        $history = $this->initialHistory();
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugasLama->id,
            'riwayat_status' => $history,
        ]);

        $this->actingAs($admin)->post(
            route('laporan.transfer-petugas', $report->id_laporan),
            ['assigned_petugas_id' => $petugasBaru->id]
        )->assertRedirect(route('laporan.show', $report->id_laporan))
            ->assertSessionHas('success');

        $updated = $report->fresh();
        $this->assertSame('Sedang Diproses', $updated->status_penanganan);
        $this->assertSame($petugasBaru->id, $updated->assigned_petugas_id);
        $this->assertSame($history, $updated->riwayat_status);

        $riwayat = DB::table('riwayat_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->where('jenis_tindakan', 'pengalihan')
            ->first();
        $this->assertNotNull($riwayat);
        $this->assertEquals($petugasLama->id, $riwayat->petugas_lama_id);
        $this->assertEquals($petugasBaru->id, $riwayat->petugas_baru_id);
        $this->assertEquals($admin->id, $riwayat->admin_id);
        $this->assertNotEmpty($riwayat->waktu_kejadian);
        $periods = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $periods);
        $this->assertSame('legacy_rekonsiliasi', $periods[0]->sumber_pencatatan);
        $this->assertEquals($petugasLama->id, $periods[0]->petugas_id);
        $this->assertNotNull($periods[0]->waktu_akhir_penugasan);
        $this->assertNull($periods[0]->waktu_aktivitas_terakhir);
        $this->assertSame('normal', $periods[1]->sumber_pencatatan);
        $this->assertEquals($petugasBaru->id, $periods[1]->petugas_id);
        $this->assertNull($periods[1]->waktu_akhir_penugasan);
        $this->assertNull($periods[1]->waktu_aktivitas_terakhir);

        $this->assertSame(1, $petugasLama->notifications()->count());
        $this->assertSame(1, $petugasBaru->notifications()->count());
        $notificationLama = $petugasLama->notifications()->first();
        $notificationBaru = $petugasBaru->notifications()->first();
        $this->assertNotNull($notificationLama);
        $this->assertNotNull($notificationBaru);
        $this->assertSame(PengalihanPetugasNotification::class, $notificationLama->type);
        $this->assertSame(PengalihanPetugasNotification::class, $notificationBaru->type);
        $this->assertSame([
            'event',
            'report_id',
            'report_number',
            'transferred_at',
            'recipient_context',
        ], array_keys($notificationLama->data));
        $this->assertSame([
            'event',
            'report_id',
            'report_number',
            'transferred_at',
            'recipient_context',
        ], array_keys($notificationBaru->data));
        $this->assertSame('assignment_transferred', $notificationLama->data['event']);
        $this->assertSame('assignment_transferred', $notificationBaru->data['event']);
        $this->assertSame('transferred', $notificationLama->data['recipient_context']);
        $this->assertSame('received', $notificationBaru->data['recipient_context']);
        $this->assertEquals($report->id_laporan, $notificationLama->data['report_id']);
        $this->assertEquals($report->id_laporan, $notificationBaru->data['report_id']);
        $this->assertSame($report->nomor_laporan, $notificationLama->data['report_number']);
        $this->assertSame($report->nomor_laporan, $notificationBaru->data['report_number']);
        $this->assertNotFalse(strtotime($notificationLama->data['transferred_at']));
        $this->assertNotFalse(strtotime($notificationBaru->data['transferred_at']));
        $this->assertNotSame($notificationLama->id, $notificationBaru->id);
        $this->assertMatchesRegularExpression(
            '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',
            $notificationLama->id
        );
        $this->assertMatchesRegularExpression(
            '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',
            $notificationBaru->id
        );
        $this->assertSame(0, DB::table('notifications')
            ->where('notifiable_id', $petugasBaru->id)
            ->where('data->event', 'initial_assignment')
            ->count());
    }

    public function test_admin_can_transfer_report_in_diproses_without_changing_status_or_status_history(): void
    {
        $admin = $this->createUser('workflow-transfer-diproses-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-transfer-diproses-owner@example.test');
        $petugasLama = $this->createUser('workflow-transfer-diproses-old@example.test', 'petugas');
        $petugasBaru = $this->createUser('workflow-transfer-diproses-new@example.test', 'petugas');
        $history = $this->initialHistory();
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Diproses',
            'assigned_petugas_id' => $petugasLama->id,
            'riwayat_status' => $history,
        ]);

        $this->actingAs($admin)->post(
            route('laporan.transfer-petugas', $report->id_laporan),
            ['assigned_petugas_id' => $petugasBaru->id]
        )->assertRedirect(route('laporan.show', $report->id_laporan))
            ->assertSessionHas('success');

        $updated = $report->fresh();
        $this->assertSame('Diproses', $updated->status_penanganan);
        $this->assertSame($petugasBaru->id, $updated->assigned_petugas_id);
        $this->assertSame($history, $updated->riwayat_status);
        $this->assertSame(1, DB::table('riwayat_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->where('petugas_lama_id', $petugasLama->id)
            ->where('petugas_baru_id', $petugasBaru->id)
            ->where('admin_id', $admin->id)
            ->where('jenis_tindakan', 'pengalihan')
            ->count());
        $this->assertSame(1, $petugasLama->notifications()->count());
        $this->assertSame(1, $petugasBaru->notifications()->count());
        $notificationLama = $petugasLama->notifications()->first();
        $notificationBaru = $petugasBaru->notifications()->first();
        $this->assertNotNull($notificationLama);
        $this->assertNotNull($notificationBaru);
        $this->assertSame(
            'assignment_transferred',
            $notificationLama->data['event']
        );
        $this->assertSame(
            'assignment_transferred',
            $notificationBaru->data['event']
        );
        $this->assertSame('transferred', $notificationLama->data['recipient_context']);
        $this->assertSame('received', $notificationBaru->data['recipient_context']);
        $this->assertEquals($report->id_laporan, $notificationLama->data['report_id']);
        $this->assertEquals($report->id_laporan, $notificationBaru->data['report_id']);
    }

    public function test_failed_second_transfer_notification_insert_rolls_back_assignment_period_history_and_notifications(): void
    {
        $admin = $this->createUser('workflow-transfer-second-notification-failure-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-transfer-second-notification-failure-owner@example.test');
        $petugasLama = $this->createUser('workflow-transfer-second-notification-failure-old@example.test', 'petugas');
        $petugasBaru = $this->createUser('workflow-transfer-second-notification-failure-new@example.test', 'petugas');
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $history = $report->riwayat_status;
        $notificationInsertCount = 0;
        $databaseConnection = DB::connection();

        $databaseConnection->beforeExecuting(
            function ($query, $bindings, $executingConnection) use (
                &$notificationInsertCount,
                $databaseConnection
            ): void {
                if ($executingConnection !== $databaseConnection
                    || preg_match(
                        '/^insert\s+into\s+(?:"notifications"|`notifications`|\[notifications\]|notifications)(?:\s|\()/i',
                        ltrim($query)
                    ) !== 1) {
                    return;
                }

                $notificationInsertCount++;
                if ($notificationInsertCount === 2) {
                    throw new \RuntimeException('Simulated second transfer notification insert failure.');
                }
            }
        );

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->post(
                route('laporan.transfer-petugas', $report->id_laporan),
                ['assigned_petugas_id' => $petugasBaru->id]
            );
            $this->fail('A failed second notification insert must abort the transfer transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Simulated second transfer notification insert failure.',
                $exception->getMessage()
            );
        }

        $this->assertSame(2, $notificationInsertCount);
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $this->assertSame($history, $report->fresh()->riwayat_status);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->where('jenis_tindakan', 'pengalihan')
            ->count());
        $this->assertSame(0, DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->count());
        $this->assertSame(0, $petugasLama->notifications()->count());
        $this->assertSame(0, $petugasBaru->notifications()->count());
        $this->assertSame(0, DB::table('notifications')
            ->where('data->event', 'assignment_transferred')
            ->count());
    }

    public function test_transfer_a_to_b_to_a_creates_three_distinct_assignment_periods(): void
    {
        $admin = $this->createUser('workflow-transfer-cycle-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-transfer-cycle-owner@example.test');
        $petugasA = $this->createUser('workflow-transfer-cycle-a@example.test', 'petugas');
        $petugasB = $this->createUser('workflow-transfer-cycle-b@example.test', 'petugas');
        $report = $this->createReport($pelapor);

        $this->actingAs($admin)->put(route('laporan.update-status', $report->id_laporan), [
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugasA->id,
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('laporan.transfer-petugas', $report->id_laporan), [
            'assigned_petugas_id' => $petugasB->id,
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('laporan.transfer-petugas', $report->id_laporan), [
            'assigned_petugas_id' => $petugasA->id,
        ])->assertSessionHas('success');

        $periods = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->orderBy('id')
            ->get();
        $this->assertCount(3, $periods);
        $this->assertSame([
            (int) $petugasA->id,
            (int) $petugasB->id,
            (int) $petugasA->id,
        ], $periods->pluck('petugas_id')->map(fn ($id): int => (int) $id)->all());
        $this->assertNotNull($periods[0]->waktu_akhir_penugasan);
        $this->assertNotNull($periods[1]->waktu_akhir_penugasan);
        $this->assertNull($periods[2]->waktu_akhir_penugasan);
        $this->assertSame(1, $periods->whereNull('waktu_akhir_penugasan')->count());
    }

    public function test_admin_transfer_rejects_unassigned_reports_same_target_invalid_target_and_disallowed_statuses(): void
    {
        $admin = $this->createUser('workflow-transfer-invalid-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-transfer-invalid-owner@example.test');
        $petugasLama = $this->createUser('workflow-transfer-invalid-old@example.test', 'petugas');
        $petugasBaru = $this->createUser('workflow-transfer-invalid-new@example.test', 'petugas');
        $petugasNonaktif = $this->createUser('workflow-transfer-invalid-inactive@example.test', 'petugas', false);
        $pengguna = $this->createUser('workflow-transfer-invalid-user@example.test');

        $cases = [
            [
                'status' => 'Sedang Diproses',
                'petugas' => null,
                'target' => $petugasBaru->id,
                'validation_error' => false,
            ],
            [
                'status' => 'Sedang Diproses',
                'petugas' => $petugasLama->id,
                'target' => $petugasLama->id,
                'validation_error' => false,
            ],
            [
                'status' => 'Sedang Diproses',
                'petugas' => $petugasLama->id,
                'target' => $pengguna->id,
                'validation_error' => true,
            ],
            [
                'status' => 'Sedang Diproses',
                'petugas' => $petugasLama->id,
                'target' => $petugasNonaktif->id,
                'validation_error' => true,
            ],
            [
                'status' => 'Menunggu Verifikasi',
                'petugas' => $petugasLama->id,
                'target' => $petugasBaru->id,
                'validation_error' => false,
            ],
            [
                'status' => 'Selesai',
                'petugas' => $petugasLama->id,
                'target' => $petugasBaru->id,
                'validation_error' => false,
            ],
            [
                'status' => 'Ditolak',
                'petugas' => $petugasLama->id,
                'target' => $petugasBaru->id,
                'validation_error' => false,
            ],
        ];

        foreach ($cases as $index => $case) {
            $history = $this->initialHistory();
            $report = $this->createReport($pelapor, [
                'status_penanganan' => $case['status'],
                'assigned_petugas_id' => $case['petugas'],
                'riwayat_status' => $history,
            ]);

            $response = $this->actingAs($admin)
                ->from(route('laporan.show', $report->id_laporan))
                ->post(route('laporan.transfer-petugas', $report->id_laporan), [
                    'assigned_petugas_id' => $case['target'],
                ])
                ->assertRedirect(route('laporan.show', $report->id_laporan));

            if ($case['validation_error']) {
                $response->assertSessionHasErrors('assigned_petugas_id');
            } else {
                $response->assertSessionHas('error');
            }

            $this->assertDatabaseHas('laporan', [
                'id_laporan' => $report->id_laporan,
                'status_penanganan' => $case['status'],
                'assigned_petugas_id' => $case['petugas'],
            ]);
            $this->assertSame($history, $report->fresh()->riwayat_status);
            $this->assertSame(0, DB::table('riwayat_penugasan_petugas')
                ->where('laporan_id', $report->id_laporan)
                ->count());
        }

        $this->assertSame(0, DB::table('notifications')
            ->where('data->event', 'assignment_transferred')
            ->count());
    }

    public function test_non_admin_cannot_transfer_report(): void
    {
        $petugas = $this->createUser('workflow-transfer-unauthorized-petugas@example.test', 'petugas');
        $pelapor = $this->createUser('workflow-transfer-unauthorized-owner@example.test');
        $petugasLama = $this->createUser('workflow-transfer-unauthorized-old@example.test', 'petugas');
        $petugasBaru = $this->createUser('workflow-transfer-unauthorized-new@example.test', 'petugas');
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $history = $report->riwayat_status;

        $this->actingAs($petugas)->post(
            route('laporan.transfer-petugas', $report->id_laporan),
            ['assigned_petugas_id' => $petugasBaru->id]
        )->assertForbidden();

        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $this->assertSame($history, $report->fresh()->riwayat_status);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_failed_transfer_history_insert_rolls_back_assignment_and_notification(): void
    {
        $admin = $this->createUser('workflow-transfer-history-failure-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-transfer-history-failure-owner@example.test');
        $petugasLama = $this->createUser('workflow-transfer-history-failure-old@example.test', 'petugas');
        $petugasBaru = $this->createUser('workflow-transfer-history-failure-new@example.test', 'petugas');
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $history = $report->riwayat_status;

        DB::listen(function (QueryExecuted $query): void {
            if (str_starts_with(strtolower($query->sql), 'insert')
                && str_contains($query->sql, 'riwayat_penugasan_petugas')) {
                throw new \RuntimeException('Simulated transfer history insert failure.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->post(
                route('laporan.transfer-petugas', $report->id_laporan),
                ['assigned_petugas_id' => $petugasBaru->id]
            );
            $this->fail('A failed transfer history insert must abort the transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated transfer history insert failure.', $exception->getMessage());
        }

        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $this->assertSame($history, $report->fresh()->riwayat_status);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_failed_transfer_notification_insert_rolls_back_assignment_and_history(): void
    {
        $admin = $this->createUser('workflow-transfer-notification-failure-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-transfer-notification-failure-owner@example.test');
        $petugasLama = $this->createUser('workflow-transfer-notification-failure-old@example.test', 'petugas');
        $petugasBaru = $this->createUser('workflow-transfer-notification-failure-new@example.test', 'petugas');
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $history = $report->riwayat_status;

        DB::listen(function (QueryExecuted $query): void {
            if (str_starts_with(strtolower($query->sql), 'insert')
                && str_contains($query->sql, 'notifications')) {
                throw new \RuntimeException('Simulated transfer notification insert failure.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->post(
                route('laporan.transfer-petugas', $report->id_laporan),
                ['assigned_petugas_id' => $petugasBaru->id]
            );
            $this->fail('A failed transfer notification insert must abort the transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated transfer notification insert failure.', $exception->getMessage());
        }

        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $this->assertSame($history, $report->fresh()->riwayat_status);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_cancelled_transfer_notification_rolls_back_assignment_and_history(): void
    {
        $admin = $this->createUser('workflow-transfer-notification-cancel-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-transfer-notification-cancel-owner@example.test');
        $petugasLama = $this->createUser('workflow-transfer-notification-cancel-old@example.test', 'petugas');
        $petugasBaru = $this->createUser('workflow-transfer-notification-cancel-new@example.test', 'petugas');
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $history = $report->riwayat_status;

        Event::listen(NotificationSending::class, function (NotificationSending $event): ?bool {
            if ($event->notification instanceof PengalihanPetugasNotification) {
                return false;
            }

            return null;
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->post(
                route('laporan.transfer-petugas', $report->id_laporan),
                ['assigned_petugas_id' => $petugasBaru->id]
            );
            $this->fail('A cancelled transfer notification must abort the transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Notifikasi pengalihan Petugas baru tidak tersimpan.', $exception->getMessage());
        }

        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $this->assertSame($history, $report->fresh()->riwayat_status);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_transfer_does_not_overwrite_assignment_changed_before_report_lock(): void
    {
        $admin = $this->createUser('workflow-transfer-stale-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-transfer-stale-owner@example.test');
        $petugasLama = $this->createUser('workflow-transfer-stale-old@example.test', 'petugas');
        $petugasBaru = $this->createUser('workflow-transfer-stale-new@example.test', 'petugas');
        $petugasAktual = $this->createUser('workflow-transfer-stale-current@example.test', 'petugas');
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Diproses',
            'assigned_petugas_id' => $petugasLama->id,
        ]);
        $snapshotChanged = false;

        DB::listen(function (QueryExecuted $query) use ($report, $petugasAktual, &$snapshotChanged): void {
            $sql = strtolower($query->sql);
            if (! $snapshotChanged
                && str_starts_with(ltrim($sql), 'select')
                && str_contains($sql, 'laporan')
                && in_array($report->id_laporan, $query->bindings, true)) {
                $snapshotChanged = true;
                DB::table('laporan')
                    ->where('id_laporan', $report->id_laporan)
                    ->update(['assigned_petugas_id' => $petugasAktual->id]);
            }
        });

        $this->actingAs($admin)
            ->from(route('laporan.show', $report->id_laporan))
            ->post(route('laporan.transfer-petugas', $report->id_laporan), [
                'assigned_petugas_id' => $petugasBaru->id,
            ])
            ->assertRedirect(route('laporan.show', $report->id_laporan))
            ->assertSessionHas('error');

        $this->assertTrue($snapshotChanged);
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Diproses',
            'assigned_petugas_id' => $petugasAktual->id,
        ]);
        $this->assertSame(0, DB::table('riwayat_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->where('jenis_tindakan', 'pengalihan')
            ->count());
        $this->assertSame(0, $petugasBaru->notifications()->count());
    }

    private function createUser(string $email, string $role = 'pengguna', bool $active = true): User
    {
        return User::create([
            'name' => 'Akun Workflow',
            'email' => $email,
            'no_id_card' => $role === 'petugas' ? 'ID-'.$email : null,
            'role' => $role,
            'is_active' => $active,
            'password' => Hash::make('Password123!'),
        ]);
    }

    private function createReport(User $pelapor, array $attributes = []): Laporan
    {
        return Laporan::create($attributes + [
            'nomor_laporan' => 'LAP-'.uniqid(),
            'id_pengguna' => $pelapor->id,
            'kategori' => 'Kekerasan',
            'status_penanganan' => 'Menunggu Verifikasi',
        ]);
    }

    private function initialHistory(): array
    {
        return [[
            'status' => 'Menunggu Verifikasi',
            'pesan' => 'Laporan diterima.',
            'pada' => now()->subMinute()->toIso8601String(),
            'oleh' => 'Sistem',
            'legacy_field' => 'Tetap dipertahankan.',
        ]];
    }
}
