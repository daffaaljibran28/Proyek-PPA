<?php

namespace App\Http\Controllers;

use App\Models\Laporan;
use App\Notifications\MobileReportNotification;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PetugasApiController extends Controller
{
    private const ASSIGNMENT_NOTIFICATION_EVENTS = [
        'initial_assignment',
    ];

    private const ACTIVE_STATUSES = ['Sedang Diproses', 'Diproses'];

    private const VISIBLE_STATUSES = ['Sedang Diproses', 'Diproses', 'Selesai'];

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'password_lama' => ['required', 'string'],
            'password_baru' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $petugas = $request->user();
        if (! Hash::check($validated['password_lama'], $petugas->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Password lama tidak sesuai.',
            ], 422);
        }

        $petugas->password = Hash::make($validated['password_baru']);
        $petugas->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Password berhasil diubah.',
        ]);
    }

    public function dashboard(Request $request)
    {
        $petugasId = (int) $request->user()->id;
        $jumlahTugas = Laporan::where('assigned_petugas_id', $petugasId)
            ->whereIn('status_penanganan', self::ACTIVE_STATUSES)
            ->count();

        $laporanTerakhir = DB::table('masa_penugasan_petugas as masa')
            ->join('laporan', 'laporan.id_laporan', '=', 'masa.laporan_id')
            ->where('masa.petugas_id', $petugasId)
            ->whereNotNull('masa.waktu_aktivitas_terakhir')
            ->orderByDesc('masa.waktu_aktivitas_terakhir')
            ->orderByDesc('masa.id')
            ->select([
                'laporan.id_laporan',
                'laporan.nomor_laporan',
                'laporan.kategori',
                'laporan.assigned_petugas_id',
            ])
            ->selectRaw(
                'CASE WHEN laporan.assigned_petugas_id = ? AND laporan.status_penanganan IN (?, ?, ?) '
                    .'THEN laporan.status_penanganan ELSE NULL END AS status_penanganan',
                array_merge([$petugasId], self::VISIBLE_STATUSES)
            )
            ->first();

        $laporanTerakhirData = $laporanTerakhir === null
            ? null
            : $this->lastHandledReportData($laporanTerakhir, $petugasId);

        return response()->json([
            'status' => 'success',
            'data' => [
                'name' => $request->user()->name,
                'jumlah_tugas' => $jumlahTugas,
                'laporan_terakhir_ditangani' => $laporanTerakhirData,
            ],
        ]);
    }

    public function reports(Request $request)
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(self::VISIBLE_STATUSES)],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Laporan::where('assigned_petugas_id', $request->user()->id)
            ->whereIn('status_penanganan', self::VISIBLE_STATUSES)
            ->orderByDesc('created_at')
            ->orderByDesc('id_laporan');

        if (isset($validated['status'])) {
            $query->where('status_penanganan', $validated['status']);
        }

        $search = trim($validated['search'] ?? '');
        if ($search !== '') {
            $query->where(function ($searchQuery) use ($search): void {
                $pattern = '%'.$search.'%';
                $searchQuery
                    ->where('nomor_laporan', 'like', $pattern)
                    ->orWhere('kategori', 'like', $pattern)
                    ->orWhere('lokasi_kejadian', 'like', $pattern);
            });
        }

        $reports = $query->paginate(
            $validated['per_page'] ?? 15,
            [
                'id_laporan',
                'nomor_laporan',
                'kategori',
                'tanggal_kejadian',
                'lokasi_kejadian',
                'status_penanganan',
                'created_at',
            ],
            'page',
            $validated['page'] ?? 1
        );
        $reports->getCollection()->each(
            static fn (Laporan $report) => $report->makeHidden(['bukti_lampiran', 'riwayat_status'])
        );

        return response()->json([
            'status' => 'success',
            'data' => $reports->items(),
            'pagination' => [
                'current_page' => $reports->currentPage(),
                'per_page' => $reports->perPage(),
                'last_page' => $reports->lastPage(),
                'total' => $reports->total(),
                'has_more' => $reports->hasMorePages(),
            ],
        ]);
    }

    public function notifications(Request $request)
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $notifications = $this->assignmentNotifications($request)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15, ['id', 'data', 'read_at', 'created_at'], 'page', $validated['page'] ?? null);

        $data = $notifications->getCollection()
            ->map(static function ($notification): array {
                $payload = $notification->data;

                return [
                    'id' => $notification->id,
                    'event' => $payload['event'],
                    'report_id' => $payload['report_id'] ?? null,
                    'report_number' => $payload['report_number'] ?? null,
                    'assigned_at' => $payload['assigned_at'] ?? null,
                    'read_at' => $notification->read_at?->toIso8601String(),
                    'created_at' => $notification->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'per_page' => $notifications->perPage(),
                'last_page' => $notifications->lastPage(),
                'total' => $notifications->total(),
                'has_more' => $notifications->hasMorePages(),
            ],
        ]);
    }

    public function unreadNotificationCount(Request $request)
    {
        $count = $this->assignmentNotifications($request)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'status' => 'success',
            'data' => [
                'unread_count' => $count,
            ],
        ]);
    }

    public function markNotificationAsRead(Request $request, string $notificationId)
    {
        $notification = $this->assignmentNotifications($request)
            ->whereKey($notificationId)
            ->firstOrFail();

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $notification->id,
                'read_at' => $notification->read_at?->toIso8601String(),
            ],
        ]);
    }

    public function showReport(Request $request, int $id)
    {
        $report = $this->assignedReport($request, $id);

        return response()->json([
            'status' => 'success',
            'data' => $this->petugasReport($report),
        ]);
    }

    public function evidence(Request $request, int $id, int $index)
    {
        $report = $this->assignedReport($request, $id);
        $files = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $report->bukti_lampiran)
        )));
        $path = $files[$index] ?? abort(404);
        $segments = explode('/', $path);

        abort_unless(
            ! str_contains($path, '\\')
                && count($segments) >= 3
                && $segments[0] === 'laporan'
                && $segments[1] === (string) $report->id_laporan
                && ! in_array('', $segments, true)
                && ! in_array('.', $segments, true)
                && ! in_array('..', $segments, true),
            404
        );

        $disk = Storage::disk('local');
        $diskRoot = realpath($disk->path(''));
        $reportsRoot = realpath($disk->path('laporan'));
        $reportRoot = realpath($disk->path('laporan/'.$report->id_laporan));
        $filePath = realpath($disk->path($path));
        $isWithin = static fn (string $path, string $directory): bool => str_starts_with(
            $path,
            rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR
        );

        abort_unless(
            $diskRoot !== false
                && $reportsRoot !== false
                && $reportRoot !== false
                && $filePath !== false
                && $isWithin($reportsRoot, $diskRoot)
                && $isWithin($reportRoot, $reportsRoot)
                && $isWithin($filePath, $reportRoot)
                && is_file($filePath),
            404
        );

        return $disk->response(
            $path,
            basename($path),
            ['Cache-Control' => 'private, no-store'],
            'inline'
        );
    }

    public function updateHandling(Request $request, int $id)
    {
        $validated = $request->validate([
            'status_penanganan' => ['required', Rule::in(['Diproses', 'Selesai'])],
        ]);

        $report = DB::transaction(function () use (
            $request,
            $id,
            $validated
        ): Laporan {
            $report = $this->assignedReport($request, $id, lockForUpdate: true);

            if (! in_array($report->status_penanganan, self::ACTIVE_STATUSES, true)) {
                abort(422, 'Laporan ini tidak lagi dapat diperbarui.');
            }

            $statusTujuan = $validated['status_penanganan'];
            $transisiDiizinkan = match ($report->status_penanganan) {
                'Sedang Diproses' => $statusTujuan === 'Diproses',
                'Diproses' => $statusTujuan === 'Selesai',
                default => false,
            };

            abort_unless($transisiDiizinkan, 422, 'Transisi status laporan tidak diizinkan.');
            $report->status_penanganan = $statusTujuan;

            $riwayat = $report->riwayat_status ?? [];
            $riwayat[] = [
                'status' => $report->status_penanganan,
                'pesan' => null,
                'pada' => now()->toIso8601String(),
                'oleh' => 'Petugas',
            ];
            $report->riwayat_status = $riwayat;
            $report->notifikasi_dihapus = false;

            if (! $report->save()) {
                throw new \RuntimeException('Gagal menyimpan perubahan penanganan laporan.');
            }
            MobileReportNotification::notifyStatusChangedForMobileReport($report);

            $period = $this->ensureActiveAssignmentPeriodForHandling(
                $report,
                (int) $request->user()->id
            );
            $waktuAktivitas = now();
            $updated = DB::table('masa_penugasan_petugas')
                ->where('id', $period->id)
                ->where('laporan_id', $report->id_laporan)
                ->where('petugas_id', $request->user()->id)
                ->whereNull('waktu_akhir_penugasan')
                ->update([
                    'waktu_aktivitas_terakhir' => $waktuAktivitas,
                    'updated_at' => $waktuAktivitas,
                ]);

            if ($updated !== 1
                && ! DB::table('masa_penugasan_petugas')
                    ->where('id', $period->id)
                    ->where('laporan_id', $report->id_laporan)
                    ->where('petugas_id', $request->user()->id)
                    ->whereNull('waktu_akhir_penugasan')
                    ->where('waktu_aktivitas_terakhir', $waktuAktivitas)
                    ->exists()) {
                throw new \RuntimeException('Gagal mencatat aktivitas terakhir Petugas.');
            }

            return $report->fresh();
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Penanganan laporan berhasil diperbarui.',
            'data' => $this->petugasReport($report),
        ]);
    }

    private function assignedReport(Request $request, int $id, bool $lockForUpdate = false): Laporan
    {
        $query = Laporan::where('assigned_petugas_id', $request->user()->id)
            ->whereIn('status_penanganan', self::VISIBLE_STATUSES);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($id);
    }

    private function ensureActiveAssignmentPeriodForHandling(Laporan $report, int $petugasId): object
    {
        $periods = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $report->id_laporan)
            ->whereNull('waktu_akhir_penugasan')
            ->orderBy('id')
            ->lockForUpdate()
            ->limit(2)
            ->get();

        if ($periods->count() > 1) {
            throw new \RuntimeException('Laporan memiliki lebih dari satu masa penugasan aktif.');
        }

        $period = $periods->first();
        if ($period !== null) {
            if ((int) $period->petugas_id !== $petugasId) {
                throw new \RuntimeException('Masa penugasan aktif tidak sesuai dengan Petugas laporan.');
            }

            return $period;
        }

        $waktuPencatatan = now();
        $periodId = DB::table('masa_penugasan_petugas')->insertGetId([
            'laporan_id' => $report->id_laporan,
            'petugas_id' => $petugasId,
            'waktu_mulai_penugasan' => $waktuPencatatan,
            'waktu_akhir_penugasan' => null,
            'waktu_aktivitas_terakhir' => null,
            'sumber_pencatatan' => 'legacy_rekonsiliasi',
            'created_at' => $waktuPencatatan,
            'updated_at' => $waktuPencatatan,
        ]);

        if (! $periodId) {
            throw new \RuntimeException('Gagal merekonsiliasi masa penugasan Petugas.');
        }

        $period = DB::table('masa_penugasan_petugas')
            ->where('id', $periodId)
            ->lockForUpdate()
            ->first();

        if ($period === null) {
            throw new \RuntimeException('Masa penugasan Petugas tidak dapat dibaca kembali.');
        }

        return $period;
    }

    private function lastHandledReportData(object $laporan, int $petugasId): array
    {
        $assignedPetugasId = $laporan->assigned_petugas_id === null
            ? null
            : (int) $laporan->assigned_petugas_id;
        $dapatDiakses = $assignedPetugasId === $petugasId
            && $laporan->status_penanganan !== null;

        $data = [
            'id_laporan' => $laporan->id_laporan,
            'nomor_laporan' => $laporan->nomor_laporan,
            'kategori' => $laporan->kategori,
            'dapat_diakses' => $dapatDiakses,
        ];

        if ($dapatDiakses) {
            $data['status_penanganan'] = $laporan->status_penanganan;
        }

        return $data;
    }

    private function assignmentNotifications(Request $request): MorphMany
    {
        return $request->user()
            ->notifications()
            ->whereIn('data->event', self::ASSIGNMENT_NOTIFICATION_EVENTS);
    }

    private function petugasReport(Laporan $report): array
    {
        $report->setAttribute(
            'riwayat_status',
            collect($report->riwayat_status ?? [])
                ->filter(fn ($entry): bool => is_array($entry))
                ->map(fn (array $entry): array => array_intersect_key(
                    $entry,
                    array_flip(['status', 'pesan', 'pada', 'oleh'])
                ))
                ->values()
                ->all()
        );

        return $report->makeHidden([
            'id_pengguna',
            'assigned_petugas_id',
            'notification_read_events',
            'catatan_admin',
            'catatan_petugas',
            'pesan_pelapor',
        ])->toArray();
    }
}
