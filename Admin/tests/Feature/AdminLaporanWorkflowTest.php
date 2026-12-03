<?php

namespace Tests\Feature;

use App\Models\Laporan;
use App\Models\User;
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
        ]);

        $response = $this->actingAs($admin)->put(route('laporan.update-status', $report->id_laporan), [
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugas->id,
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
            'pesan' => null,
            'oleh' => $admin->name,
        ], array_intersect_key($updated->riwayat_status[1], array_flip(['status', 'pesan', 'oleh'])));
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Sedang Diproses',
            'assigned_petugas_id' => $petugas->id,
            'catatan_admin' => 'Catatan lama.',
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
            ['email' => null, 'id' => null, 'message' => 'Pilih Petugas aktif terlebih dahulu untuk memproses laporan.'],
            ['email' => $inactivePetugas->email, 'id' => $inactivePetugas->id, 'message' => 'Petugas yang dipilih tidak tersedia atau sudah tidak aktif. Silakan pilih Petugas lain.'],
            ['email' => $nonPetugas->email, 'id' => $nonPetugas->id, 'message' => 'Petugas yang dipilih tidak tersedia atau sudah tidak aktif. Silakan pilih Petugas lain.'],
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
                ->assertSessionHasErrors([
                    'assigned_petugas_id' => $case['message'],
                ]);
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
        ]);

        $response->assertRedirect('/laporan')
            ->assertSessionHas('success');
        $updated = $report->fresh();
        $this->assertSame('Ditolak', $updated->status_penanganan);
        $this->assertSame($petugas->id, $updated->assigned_petugas_id);
        $this->assertCount(2, $updated->riwayat_status);
        $this->assertSame($history[0], $updated->riwayat_status[0]);
        $this->assertSame('Ditolak', $updated->riwayat_status[1]['status']);
        $this->assertNull($updated->riwayat_status[1]['pesan']);
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $report->id_laporan,
            'status_penanganan' => 'Ditolak',
            'assigned_petugas_id' => $petugas->id,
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

    public function test_admin_report_details_do_not_display_legacy_notes_for_any_status(): void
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
            $report = $this->createReport($pelapor, [
                'status_penanganan' => $status,
                'catatan_admin' => $adminNote,
                'catatan_petugas' => $petugasNote,
            ]);

            $this->actingAs($admin)
                ->get(route('laporan.show', $report->id_laporan))
                ->assertOk()
                ->assertDontSee('Catatan internal Admin')
                ->assertDontSee('Catatan internal Petugas')
                ->assertDontSee($adminNote)
                ->assertDontSee($petugasNote)
                ->assertDontSee('Pesan untuk Pelapor')
                ->assertSeeText('Riwayat Masa Penugasan Petugas')
                ->assertSeeText('Belum ada riwayat masa penugasan yang tercatat.');
        }
    }

    public function test_admin_report_detail_shows_all_assignment_periods_in_order_and_keeps_completed_report_read_only(): void
    {
        $admin = $this->createUser('workflow-period-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-period-owner@example.test');
        $petugas = $this->createUser('workflow-period-petugas@example.test', 'petugas');
        $petugas->name = 'Petugas Riwayat';
        $petugas->no_id_card = 'ID-HIST-001';
        $petugas->save();
        $petugasLain = $this->createUser('workflow-period-other-petugas@example.test', 'petugas');
        $petugasLain->name = 'Petugas Laporan Lain';
        $petugasLain->save();
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Selesai',
            'assigned_petugas_id' => $petugas->id,
        ]);
        $otherReport = $this->createReport($pelapor);

        $this->createAssignmentPeriod(
            $report,
            $petugas,
            '2026-11-02 10:00:00',
            '2026-11-02 11:15:00',
            '2026-11-03 14:30:00'
        );
        $this->createAssignmentPeriod(
            $report,
            $petugas,
            '2026-11-01 09:00:00',
            null,
            null
        );
        $this->createAssignmentPeriod(
            $otherReport,
            $petugasLain,
            '2026-10-01 08:00:00',
            null,
            null
        );

        $response = $this->actingAs($admin)
            ->get(route('laporan.show', $report->id_laporan))
            ->assertOk()
            ->assertSeeText('Petugas Riwayat')
            ->assertSeeInOrder(['1 Nov 2026, 09:00', '2 Nov 2026, 10:00'])
            ->assertSeeText('2 Nov 2026, 11:15')
            ->assertSeeText('3 Nov 2026, 14:30')
            ->assertSeeText('Laporan sudah selesai. Data dan status dikunci dan hanya dapat dilihat.')
            ->assertDontSee('Petugas Laporan Lain')
            ->assertDontSeeText('Periode 1')
            ->assertDontSeeText('Periode 2')
            ->assertDontSee(route('laporan.update-status', $report->id_laporan))
            ->assertDontSee('name="status_penanganan"');

        $responseText = strip_tags($response->getContent());
        $normalizedResponseText = preg_replace('/\s+/', ' ', $responseText);
        $this->assertSame(2, substr_count($responseText, 'Belum tercatat'));
        $this->assertSame(2, substr_count($responseText, 'Petugas Riwayat'));
        $this->assertSame(2, substr_count($responseText, 'ID-HIST-001'));
        $this->assertStringContainsString('ID Card: ID-HIST-001', $normalizedResponseText);
    }

    public function test_processing_statuses_do_not_repeat_period_identity_when_it_is_shown_above(): void
    {
        $admin = $this->createUser('workflow-processing-period-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-processing-period-owner@example.test');

        foreach (['Sedang Diproses', 'Diproses'] as $index => $status) {
            $petugas = $this->createUser(
                'workflow-processing-period-petugas-'.$index.'@example.test',
                'petugas'
            );
            $petugas->name = 'Petugas Proses '.$index;
            $petugas->no_id_card = 'ID-PROSES-'.$index;
            $petugas->save();
            $report = $this->createReport($pelapor, [
                'status_penanganan' => $status,
                'assigned_petugas_id' => $petugas->id,
            ]);
            $this->createAssignmentPeriod(
                $report,
                $petugas,
                '2026-11-05 10:00:00',
                '2026-11-05 10:30:00',
                null
            );

            $response = $this->actingAs($admin)
                ->get(route('laporan.show', $report->id_laporan))
                ->assertOk()
                ->assertSeeText('Mulai penugasan')
                ->assertSeeText('Mulai penanganan')
                ->assertSeeText('Akhir penugasan')
                ->assertSeeText('5 Nov 2026, 10:00')
                ->assertSeeText('5 Nov 2026, 10:30')
                ->assertSeeText('Belum tercatat')
                ->assertDontSeeText('Periode 1')
                ->assertDontSeeText('Periode 2');

            $responseText = strip_tags($response->getContent());
            $this->assertSame(1, substr_count($responseText, 'Petugas Proses '.$index));
            $this->assertSame(1, substr_count($responseText, 'ID-PROSES-'.$index));
        }
    }

    public function test_unassigned_in_progress_report_shows_identity_from_its_period(): void
    {
        $admin = $this->createUser('workflow-unassigned-period-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-unassigned-period-owner@example.test');
        $petugas = $this->createUser(
            'workflow-unassigned-period-petugas@example.test',
            'petugas',
            false
        );
        $petugas->name = 'Petugas Periode Lama';
        $petugas->no_id_card = null;
        $petugas->save();
        $report = $this->createReport($pelapor, ['status_penanganan' => 'Sedang Diproses']);
        $this->createAssignmentPeriod(
            $report,
            $petugas,
            '2026-11-06 09:00:00',
            null,
            null
        );

        $response = $this->actingAs($admin)
            ->get(route('laporan.show', $report->id_laporan))
            ->assertOk()
            ->assertSeeText('Petugas Periode Lama')
            ->assertSeeText('06 Nov 2026, 09:00')
            ->assertSeeText('Mulai penanganan')
            ->assertSeeText('Akhir penugasan')
            ->assertSeeText('Belum tercatat')
            ->assertDontSeeText('Periode 1')
            ->assertDontSeeText('Periode 2');

        $responseText = strip_tags($response->getContent());
        $normalizedResponseText = preg_replace('/\s+/', ' ', $responseText);
        $this->assertSame(1, substr_count($responseText, 'Petugas Periode Lama'));
        $this->assertStringContainsString('ID Card: -', $normalizedResponseText);
        $this->assertSame(0, DB::table('laporan')
            ->where('id_laporan', $report->id_laporan)
            ->whereNotNull('assigned_petugas_id')
            ->count());
    }

    public function test_rejected_report_keeps_assignment_identity_in_period_history(): void
    {
        $admin = $this->createUser('workflow-rejected-period-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-rejected-period-owner@example.test');
        $petugas = $this->createUser('workflow-rejected-period-petugas@example.test', 'petugas');
        $petugas->name = 'Petugas Ditolak';
        $petugas->no_id_card = 'ID-DITOLAK';
        $petugas->save();
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Ditolak',
            'assigned_petugas_id' => $petugas->id,
        ]);
        $this->createAssignmentPeriod(
            $report,
            $petugas,
            '2026-11-07 08:00:00',
            null,
            null
        );

        $response = $this->actingAs($admin)
            ->get(route('laporan.show', $report->id_laporan))
            ->assertOk()
            ->assertSeeText('ID-DITOLAK')
            ->assertDontSeeText('Periode 1')
            ->assertDontSeeText('Periode 2');

        $responseText = strip_tags($response->getContent());
        $normalizedResponseText = preg_replace('/\s+/', ' ', $responseText);
        $this->assertStringContainsString('ID Card: ID-DITOLAK', $normalizedResponseText);
        $this->assertSame(2, substr_count($responseText, 'Petugas Ditolak'));
    }

    public function test_admin_report_detail_empty_assignment_history_does_not_repeat_current_petugas_as_history(): void
    {
        $admin = $this->createUser('workflow-empty-period-admin@example.test', 'admin');
        $pelapor = $this->createUser('workflow-empty-period-owner@example.test');
        $petugas = $this->createUser('workflow-empty-period-petugas@example.test', 'petugas');
        $petugas->name = 'Petugas Tanpa Periode';
        $petugas->save();
        $report = $this->createReport($pelapor, [
            'status_penanganan' => 'Diproses',
            'assigned_petugas_id' => $petugas->id,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('laporan.show', $report->id_laporan))
            ->assertOk()
            ->assertSeeText('Belum ada riwayat masa penugasan yang tercatat.')
            ->assertDontSeeText('Belum tercatat');

        $this->assertSame(
            1,
            substr_count(strip_tags($response->getContent()), 'Petugas Tanpa Periode')
        );
        $this->assertSame(0, DB::table('masa_penugasan_petugas')->count());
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
                ]);

            $response->assertRedirect(route('laporan.show', $report->id_laporan))
                ->assertSessionHasErrors('status_penanganan');
            $this->assertDatabaseHas('laporan', [
                'id_laporan' => $report->id_laporan,
                'status_penanganan' => 'Menunggu Verifikasi',
                'assigned_petugas_id' => $petugas->id,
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

    private function createAssignmentPeriod(
        Laporan $report,
        User $petugas,
        string $waktuMulai,
        ?string $waktuMulaiPenanganan,
        ?string $waktuAkhir
    ): void {
        DB::table('masa_penugasan_petugas')->insert([
            'laporan_id' => $report->id_laporan,
            'petugas_id' => $petugas->id,
            'waktu_mulai_penugasan' => $waktuMulai,
            'waktu_mulai_penanganan' => $waktuMulaiPenanganan,
            'waktu_akhir_penugasan' => $waktuAkhir,
            'waktu_aktivitas_terakhir' => null,
            'sumber_pencatatan' => 'normal',
            'created_at' => now(),
            'updated_at' => now(),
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
