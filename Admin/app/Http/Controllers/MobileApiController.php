<?php

namespace App\Http\Controllers;

use App\Models\Informasi;
use App\Models\Laporan;
use App\Notifications\MobileReportNotification;
use App\Services\NomorLaporanGenerator;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MobileApiController extends Controller
{
    public function informations()
    {
        $storageBaseUrl = request()->getSchemeAndHttpHost().'/storage/';
        $informationImageBaseUrl = request()->getSchemeAndHttpHost().'/api/informasi/';
        $informasis = Informasi::query()
            ->where('status', 'published')
            ->where(function ($query) {
                $query->whereNull('tanggal_publish')
                    ->orWhereDate('tanggal_publish', '<=', today());
            })
            ->latest('tanggal_publish')
            ->orderByDesc('id')
            ->paginate(10, ['id', 'judul', 'konten', 'gambar', 'video_url', 'video_path', 'tanggal_publish']);

        $informasis->getCollection()->transform(function (Informasi $informasi) use ($storageBaseUrl, $informationImageBaseUrl) {
                $informasi->gambar_url = $informasi->gambar
                    ? $informationImageBaseUrl.$informasi->id.'/gambar'
                    : null;
                $informasi->video_file_url = $informasi->video_path ? $storageBaseUrl.$informasi->video_path : null;

                return $informasi;
            });

        return response()->json([
            'status' => 'success',
            'data' => $informasis->items(),
            'current_page' => $informasis->currentPage(),
            'last_page' => $informasis->lastPage(),
            'per_page' => $informasis->perPage(),
            'total' => $informasis->total(),
        ]);
    }

    public function informationImage(int $id)
    {
        $informasi = Informasi::query()
            ->where('status', 'published')
            ->where(function ($query) {
                $query->whereNull('tanggal_publish')
                    ->orWhereDate('tanggal_publish', '<=', today());
            })
            ->findOrFail($id);

        abort_unless(
            $informasi->gambar && Storage::disk('public')->exists($informasi->gambar),
            404
        );

        return Storage::disk('public')->response(
            $informasi->gambar,
            basename($informasi->gambar),
            ['Cache-Control' => 'public, max-age=3600'],
            'inline'
        );
    }

    public function reports(Request $request)
    {
        $reports = Laporan::where('id_pengguna', $request->user()->id)
            ->with(['evidenceFiles', 'statusHistoryEntries'])
            ->latest()
            ->get()
            ->map(fn (Laporan $report) => $this->pelaporReport($report));

        return response()->json(['status' => 'success', 'data' => $reports]);
    }

    public function latestReport(Request $request)
    {
        $report = Laporan::where('id_pengguna', $request->user()->id)
            ->with(['evidenceFiles', 'statusHistoryEntries'])
            ->latest()
            ->first();

        if (! $report) {
            return response()->json([
                'status' => 'empty',
                'message' => 'Belum ada laporan.',
                'data' => null,
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => $this->pelaporReport($report),
        ]);
    }

    public function storeReport(Request $request, NomorLaporanGenerator $nomorLaporanGenerator)
    {
        $laporanAktif = Laporan::where('id_pengguna', $request->user()->id)
            ->unresolved()
            ->latest()
            ->first();

        if ($laporanAktif) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda masih memiliki pengaduan yang sedang ditangani.',
            ], 422);
        }

        $validated = $request->validate([
            'kategori' => ['required', 'string', 'max:100'],
            'sebagai' => ['nullable', 'string', 'max:50'],
            'lokasi_kejadian' => ['required', 'string', 'max:255'],
            'tanggal_kejadian' => ['required', 'date'],
            'kronologi' => ['required', 'string', 'max:10000'],
            'bukti_lampiran' => ['nullable', 'array', 'max:3'],
            'bukti_lampiran.*' => ['image', 'max:3072'],
        ]);

        $report = Laporan::create([
            'nomor_laporan' => $nomorLaporanGenerator->generate(),
            'id_pengguna' => $request->user()->id,
            'nama_pelapor' => $request->user()->name,
            'kategori' => $validated['kategori'],
            'sebagai' => $validated['sebagai'] ?? null,
            'lokasi_kejadian' => $validated['lokasi_kejadian'],
            'tanggal_kejadian' => $validated['tanggal_kejadian'],
            'kronologi' => $validated['kronologi'],
            'status_penanganan' => 'Menunggu Verifikasi',
        ]);

        $paths = [];
        foreach ($request->file('bukti_lampiran', []) as $file) {
            $paths[] = $file->store('laporan/'.$report->id_laporan, 'local');
        }

        if ($paths !== []) {
            $report->bukti_lampiran = implode(',', $paths);
            $report->save();
        }

        $report->appendStatusHistory([
            'status' => 'Menunggu Verifikasi',
            'pesan' => null,
            'pada' => now()->toIso8601String(),
            'oleh' => 'Sistem',
        ]);
        MobileReportNotification::notifyCreatedForMobileReport($report);

        return response()->json([
            'status' => 'success',
            'message' => 'Laporan berhasil terkirim ke admin.',
            'data' => $this->pelaporReport($report->fresh()),
        ], 201);
    }

    public function updateReport(Request $request, int $id)
    {
        $report = $this->ownedReport($request, $id);
        abort_unless($report->status_penanganan === 'Menunggu Verifikasi', 422, 'Laporan yang sudah diproses tidak dapat diubah.');

        $validated = $request->validate([
            'kategori' => ['sometimes', 'required', 'string', 'max:100'],
            'lokasi' => ['sometimes', 'required', 'string', 'max:255'],
            'lokasi_kejadian' => ['sometimes', 'required', 'string', 'max:255'],
            'kronologi' => ['sometimes', 'required', 'string', 'max:10000'],
        ]);

        if (array_key_exists('lokasi', $validated)) {
            $validated['lokasi_kejadian'] = $validated['lokasi'];
            unset($validated['lokasi']);
        }

        $report->fill($validated)->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Laporan berhasil diperbarui.',
            'data' => $this->pelaporReport($report->fresh()),
        ]);
    }

    public function deleteReport(Request $request, int $id)
    {
        $report = $this->ownedReport($request, $id);
        abort_unless(
            $report->status_penanganan === 'Menunggu Verifikasi',
            422,
            'Laporan hanya dapat dihapus sebelum mulai diproses.'
        );
        $directory = 'laporan/'.$report->id_laporan.'/';
        $paths = array_values(array_filter(
            array_map('trim', explode(',', (string) $report->bukti_lampiran)),
            fn (string $path) => str_starts_with($path, $directory)
        ));

        $report->delete();
        Storage::disk('local')->delete($paths);

        return response()->json(['status' => 'success', 'message' => 'Laporan berhasil dihapus.']);
    }

    public function evidence(Request $request, int $id, int $index)
    {
        $report = $this->ownedReport($request, $id);
        $files = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $report->bukti_lampiran)
        )));
        $path = $files[$index] ?? abort(404);

        abort_unless(
            str_starts_with($path, 'laporan/'.$report->id_laporan.'/')
                && Storage::disk('local')->exists($path),
            404
        );

        return Storage::disk('local')->response(
            $path,
            basename($path),
            ['Cache-Control' => 'private, no-store'],
            'inline'
        );
    }

    public function databaseNotifications(Request $request)
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $notifications = $this->mobileNotifications($request)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15, ['id', 'data', 'read_at', 'created_at'], 'page', $validated['page'] ?? 1);

        $data = $notifications->getCollection()
            ->map(static function ($notification): array {
                $payload = $notification->data;
                $createdAt = $notification->created_at?->toIso8601String();

                return [
                    'id' => $notification->id,
                    'event' => $payload['event'],
                    'report_id' => $payload['report_id'],
                    'report_number' => $payload['report_number'],
                    'status' => $payload['status'],
                    'message' => $payload['message'],
                    'read_at' => $notification->read_at?->toIso8601String(),
                    'created_at' => $createdAt,
                    'id_laporan' => $payload['report_id'],
                    'nomor_laporan' => $payload['report_number'],
                    'status_penanganan' => $payload['status'],
                    'pesan' => $payload['message'],
                    'updated_at' => $createdAt,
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

    public function mobileUnreadNotificationCount(Request $request)
    {
        $count = $this->mobileNotifications($request)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'status' => 'success',
            'data' => [
                'unread_count' => $count,
            ],
        ]);
    }

    public function markMobileNotificationAsRead(Request $request, string $notificationId)
    {
        $notification = $this->mobileNotifications($request)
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

    public function notifications(Request $request, int $userId)
    {
        abort_unless($request->user()->id === $userId, 403);

        $notifications = Laporan::where('id_pengguna', $userId)
            ->where('notifikasi_dihapus', false)
            ->with('statusHistoryEntries')
            ->latest('updated_at')
            ->get([
                'id_laporan',
                'nomor_laporan',
                'status_penanganan',
                'created_at',
                'updated_at',
            ])
            ->map(function (Laporan $laporan) {
                $laporan->setAttribute(
                    'pesan',
                    match ($laporan->status_penanganan) {
                        'Menunggu Verifikasi' => 'Laporan Anda telah diterima dan menunggu verifikasi.',
                        'Sedang Diproses' => 'Petugas sedang meninjau laporan Anda.',
                        'Diproses' => 'Laporan Anda sedang ditindaklanjuti oleh petugas.',
                        'Selesai' => 'Laporan Anda telah selesai ditangani.',
                        'Ditolak' => 'Laporan Anda ditolak. Silakan periksa detail laporan untuk informasi lebih lanjut.',
                        default => 'Status laporan Anda telah diperbarui.',
                    }
                );
                $laporan->setAttribute(
                    'dapat_dihapus',
                    $laporan->status_penanganan === 'Menunggu Verifikasi'
                );

                return $laporan->makeHidden('riwayat_status');
            });

        return response()->json(['status' => 'success', 'data' => $notifications]);
    }

    public function dismissNotification(Request $request, int $userId, int $reportId)
    {
        abort_unless($request->user()->id === $userId, 403);
        $report = $this->ownedReport($request, $reportId);
        $report->notifikasi_dihapus = true;
        $report->save();

        return response()->json(['status' => 'success', 'message' => 'Notifikasi berhasil disembunyikan.']);
    }

    public function updateProfile(Request $request, int $userId)
    {
        $user = $request->user();
        abort_unless($user->id === $userId, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'no_hp' => ['nullable', 'string', 'min:10', 'max:20', Rule::unique('user', 'no_hp')->ignore($user->id)],
            'alamat' => ['required', 'string', 'max:2000'],
        ]);

        $user->fill($validated)->save();

        return response()->json([
            'status' => 'success',
            'data' => $user->fresh()->makeHidden('no_id_card'),
        ]);
    }

    public function updatePassword(Request $request, int $userId)
    {
        $user = $request->user();
        abort_unless($user->id === $userId, 403);

        $validated = $request->validate([
            'password_lama' => ['required', 'string'],
            'password_baru' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($validated['password_lama'], $user->password)) {
            return response()->json(['message' => 'Password lama tidak sesuai.'], 422);
        }

        $user->password = Hash::make($validated['password_baru']);
        $user->save();

        return response()->json(['status' => 'success', 'message' => 'Password berhasil diperbarui.']);
    }

    private function ownedReport(Request $request, int $id): Laporan
    {
        return Laporan::where('id_pengguna', $request->user()->id)
            ->findOrFail($id);
    }

    private function mobileNotifications(Request $request): MorphMany
    {
        return $request->user()
            ->notifications()
            ->where('type', MobileReportNotification::class)
            ->whereIn('data->event', [
                MobileReportNotification::EVENT_CREATED,
                MobileReportNotification::EVENT_STATUS_CHANGED,
            ]);
    }

    private function pelaporReport(Laporan $report): Laporan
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
            'catatan_admin',
            'catatan_petugas',
            'pesan_pelapor',
            'assigned_petugas_id',
            'notification_read_events',
        ]);
    }
}
