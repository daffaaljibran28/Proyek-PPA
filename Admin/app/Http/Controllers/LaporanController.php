<?php

namespace App\Http\Controllers;

use App\Models\Laporan;
use App\Models\User;
use App\Notifications\PengalihanPetugasNotification;
use App\Notifications\PenugasanAwalPetugasNotification;
use App\Services\Chat\ChatService;
use App\Services\Firebase\FirebaseException;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class LaporanController extends Controller
{
    private const ASSIGNMENT_PERIOD_NORMAL = 'normal';

    private const ASSIGNMENT_PERIOD_LEGACY = 'legacy_rekonsiliasi';

    /**
     * Menyimpan Laporan Baru dengan Pencegahan Spam & Redundansi
     */
    public function store(Request $request)
    {
        $tanggal = $request->tanggal_kejadian;
        try {
            if ($tanggal && str_contains($tanggal, '-')) {
                $parts = explode('-', $tanggal);
                if (strlen($parts[0]) == 2) {
                    $tanggal = Carbon::createFromFormat('d-m-Y', $request->tanggal_kejadian)->format('Y-m-d');
                }
            }
        } catch (\Exception $e) {
            $tanggal = date('Y-m-d');
        }

        // ========================================================
        // PENCEGAHAN REDUNDANSI & SPAM (Maksimal 10 menit terakhir)
        // ========================================================
        $idPengguna = $request->id_pengguna ?? 1;
        $isSpam = Laporan::where('id_pengguna', $idPengguna)
            ->where('created_at', '>=', Carbon::now()->subMinutes(10))
            ->where(function ($query) use ($request) {
                $query->where('kronologi', $request->kronologi)
                      ->orWhere(function ($q) use ($request) {
                          $q->where('kategori', $request->kategori)
                            ->where('lokasi_kejadian', $request->lokasi_kejadian);
                      });
            })
            ->exists();

        if ($isSpam) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Laporan serupa sudah pernah dikirimkan baru-baru ini. Mohon tunggu beberapa saat untuk mencegah spam.',
            ], 422);
        }
        // ========================================================

        $nomorLaporan = 'LAP-' . date('Ymd') . '-' . rand(100, 999);

        $laporan = Laporan::create([
            'nomor_laporan'     => $nomorLaporan,
            'id_pengguna'       => $idPengguna,
            'nama_pelapor'      => $request->nama_pelapor ?? 'Revitaaa',
            'kategori'          => $request->kategori,
            'sebagai'           => $request->sebagai,
            'lokasi_kejadian'   => $request->lokasi_kejadian,
            'tanggal_kejadian'  => $tanggal,
            'kronologi'         => $request->kronologi,
            'bukti_lampiran'    => $request->bukti_lampiran,
            'status_penanganan' => 'Menunggu Verifikasi',
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Laporan berhasil dibuat',
            'data'    => $laporan,
        ], 201);
    }

    /**
     * Dashboard Admin dengan Filter Harian / Bulanan & Sinkronisasi Status
     */
    public function dashboard(Request $request)
    {
        $validated = $request->validate([
            'filter' => ['sometimes', 'required', Rule::in(['hari', 'bulan'])],
            'tanggal' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'bulan' => ['sometimes', 'nullable', 'date_format:Y-m'],
        ]);

        $filter  = $validated['filter'] ?? 'bulan';
        $tanggal = $validated['tanggal'] ?? now()->format('Y-m-d');
        $bulan   = $validated['bulan'] ?? now()->format('Y-m');

        $query = Laporan::query();

        if ($filter === 'hari') {
            $mulaiPeriode = Carbon::parse($tanggal)->startOfDay();
            $akhirPeriode = $mulaiPeriode->copy()->addDay();
        } else {
            $mulaiPeriode = Carbon::createFromFormat('!Y-m', $bulan);
            $akhirPeriode = $mulaiPeriode->copy()->addMonth();
        }
        $query->where('created_at', '>=', $mulaiPeriode)
            ->where('created_at', '<', $akhirPeriode);

        // Total and status counts share the same created_at period filter.
        $totalLaporan       = (clone $query)->count();
        $menungguVerifikasi = (clone $query)->where('status_penanganan', 'Menunggu Verifikasi')->count();
        $terverifikasi      = (clone $query)->where('status_penanganan', 'Sedang Diproses')->count();
        $diproses           = (clone $query)->where('status_penanganan', 'Diproses')->count();
        $selesai            = (clone $query)->where('status_penanganan', 'Selesai')->count();
        $ditolak            = (clone $query)->where('status_penanganan', 'Ditolak')->count();

        // Ambil data laporan terbaru sesuai filter periode
        $laporanTerbaru     = (clone $query)->latest()->take(5)->get();

        return view('dashboard', compact(
            'totalLaporan',
            'menungguVerifikasi',
            'terverifikasi',
            'diproses',
            'selesai',
            'ditolak',
            'laporanTerbaru',
            'filter',
            'tanggal',
            'bulan'
        ));
    }

    /**
     * WEB: Daftar Seluruh Laporan
     */
    public function index(Request $request)
    {
        $query = Laporan::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nomor_laporan', 'like', "%{$search}%")
                  ->orWhere('nama_pelapor', 'like', "%{$search}%")
                  ->orWhere('lokasi_kejadian', 'like', "%{$search}%");
            });
        }

        if ($request->filled('kategori')) {
            $kategori = trim($request->kategori);
            $query->where(function ($q) use ($kategori) {
                $q->where('kategori', 'like', "%{$kategori}%");
            });
        }

        if ($request->filled('status')) {
            $status = trim($request->status);
            if ($status === 'Sedang Diproses') {
                $query->whereIn('status_penanganan', ['Sedang Diproses', 'Diproses']);
            } else {
                $query->where('status_penanganan', $status);
            }
        }

        $laporans = $query->with('petugas:id,name')->latest()->paginate(10)->withQueryString();

        return view('laporan.index', compact('laporans'));
    }

    /**
     * Detail Satu Laporan
     */
    public function show($id)
    {
        $laporan = Laporan::where('id_laporan', $id)->firstOrFail();
        $laporan->load('petugas:id,name,no_id_card');
        $petugasAktif = User::query()
            ->where('role', 'petugas')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'no_id_card']);

        return view('laporan.show', compact('laporan', 'petugasAktif'));
    }

    /**
     * Berkas Bukti Lampiran
     */
    public function evidence(Request $request, $id, int $index)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $laporan = Laporan::where('id_laporan', $id)->firstOrFail();
        $files = array_values(array_filter(array_map('trim', explode(',', (string) $laporan->bukti_lampiran))));
        $path = $files[$index] ?? abort(404);

        abort_unless(str_starts_with($path, 'laporan/' . $laporan->id_laporan . '/') && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, basename($path), ['Cache-Control' => 'private, no-store'], 'inline');
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status_penanganan' => ['sometimes', 'required', Rule::in(['Menunggu Verifikasi', 'Sedang Diproses', 'Ditolak'])],
            'status' => ['sometimes', 'required', Rule::in(['Menunggu Verifikasi', 'Sedang Diproses', 'Ditolak'])],
            'assigned_petugas_id' => [
                'required_if:status_penanganan,Sedang Diproses',
                'required_if:status,Sedang Diproses',
                'nullable',
                'integer',
                Rule::exists('user', 'id')->where(fn ($query) => $query
                    ->where('role', 'petugas')
                    ->where('is_active', true)),
            ],
            'catatan_admin' => ['nullable', 'string', 'max:5000'],
            'pesan_pelapor' => ['nullable', 'string', 'max:2000'],
        ]);

        if (isset($validated['status_penanganan'], $validated['status'])
            && $validated['status_penanganan'] !== $validated['status']) {
            return back()
                ->withErrors(['status_penanganan' => 'Status yang dikirim tidak konsisten.'])
                ->withInput();
        }

        $statusBaru = $validated['status_penanganan'] ?? $validated['status'] ?? null;
        $pesanPelapor = trim($validated['pesan_pelapor'] ?? '');

        $adminId = (int) $request->user()->id;
        $hasil = DB::transaction(function () use ($id, $validated, $statusBaru, $pesanPelapor, $adminId): string {
            $laporan = Laporan::where('id_laporan', $id)->lockForUpdate()->firstOrFail();
            $petugasPenugasanAwal = null;

            if ($laporan->status_penanganan === 'Selesai') {
                return 'completed';
            }

            if ($statusBaru !== null && $statusBaru !== $laporan->status_penanganan) {
                if ($laporan->status_penanganan !== 'Menunggu Verifikasi'
                    || ! in_array($statusBaru, ['Sedang Diproses', 'Ditolak'], true)) {
                    return 'invalid_transition';
                }

                if ($statusBaru === 'Sedang Diproses') {
                    $petugas = User::query()
                        ->where('role', 'petugas')
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->find($validated['assigned_petugas_id']);

                    if (! $petugas) {
                        return 'inactive_petugas';
                    }

                    if ($laporan->assigned_petugas_id !== null
                        && (int) $laporan->assigned_petugas_id !== (int) $petugas->id) {
                        return 'assignment_exists';
                    }

                    $penugasanBaru = $laporan->assigned_petugas_id === null;
                    $laporan->assigned_petugas_id = $petugas->id;
                    if ($penugasanBaru) {
                        $petugasPenugasanAwal = $petugas;
                    }
                }

                $laporan->status_penanganan = $statusBaru;
            }

            $riwayat = $laporan->riwayat_status ?? [];
            $statusBerubah = $statusBaru !== null && $statusBaru !== $laporan->getOriginal('status_penanganan');

            if ($statusBerubah || $pesanPelapor !== '') {
                $riwayat[] = [
                    'status' => $laporan->status_penanganan,
                    'pesan' => $pesanPelapor !== '' ? $pesanPelapor : null,
                    'pada' => now()->toIso8601String(),
                    'oleh' => auth()->user()->name,
                ];
                $laporan->riwayat_status = $riwayat;
                $laporan->notifikasi_dihapus = false;
            }

            if (array_key_exists('catatan_admin', $validated)) {
                $laporan->catatan_admin = $validated['catatan_admin'];
            }

            if ($pesanPelapor !== '') {
                $laporan->pesan_pelapor = $pesanPelapor;
            }

            if (! $laporan->save()) {
                throw new \RuntimeException('Gagal menyimpan perubahan laporan sebelum penugasan.');
            }

            if ($laporan->status_penanganan === 'Sedang Diproses'
                && $laporan->assigned_petugas_id !== null) {
                $this->ensureActiveAssignmentPeriod(
                    (int) $laporan->id_laporan,
                    (int) $laporan->assigned_petugas_id,
                    $petugasPenugasanAwal === null
                        ? self::ASSIGNMENT_PERIOD_LEGACY
                        : self::ASSIGNMENT_PERIOD_NORMAL
                );
            }

            if ($petugasPenugasanAwal !== null) {
                $this->recordInitialPetugasAssignment(
                    $laporan,
                    $petugasPenugasanAwal,
                    $adminId
                );
            }

            return 'updated';
        });

        if ($hasil !== 'updated') {
            $message = match ($hasil) {
                'completed' => 'Laporan yang sudah selesai tidak dapat diubah.',
                'inactive_petugas' => 'Petugas yang dipilih sudah tidak aktif. Silakan pilih Petugas aktif.',
                'assignment_exists' => 'Laporan ini sudah memiliki Petugas. Assignment yang ada tidak diubah.',
                default => 'Admin hanya dapat memverifikasi atau menolak laporan yang masih menunggu verifikasi.',
            };

            return redirect()
                ->route('laporan.show', $id)
                ->with('error', $message);
        }

        return redirect()->route('laporan.index')
            ->with('success', 'Status laporan berhasil diperbarui!');
    }

    public function assignPetugas(Request $request, int $id)
    {
        $validated = $request->validate([
            'assigned_petugas_id' => [
                'required',
                'integer',
                Rule::exists('user', 'id')->where(fn ($query) => $query
                    ->where('role', 'petugas')
                    ->where('is_active', true)),
            ],
        ]);

        $adminId = (int) $request->user()->id;
        $hasil = DB::transaction(function () use ($id, $validated, $adminId): string {
            $laporan = Laporan::where('id_laporan', $id)->lockForUpdate()->firstOrFail();

            if ($laporan->status_penanganan !== 'Sedang Diproses') {
                return 'invalid_status';
            }

            if ($laporan->assigned_petugas_id !== null) {
                return 'already_assigned';
            }

            $petugas = User::query()
                ->where('role', 'petugas')
                ->where('is_active', true)
                ->lockForUpdate()
                ->find($validated['assigned_petugas_id']);

            if (! $petugas) {
                return 'inactive_petugas';
            }

            $laporan->assigned_petugas_id = $petugas->id;
            if (! $laporan->save()) {
                throw new \RuntimeException('Gagal menyimpan perubahan laporan sebelum penugasan.');
            }

            $this->ensureActiveAssignmentPeriod(
                (int) $laporan->id_laporan,
                (int) $petugas->id,
                self::ASSIGNMENT_PERIOD_NORMAL
            );
            $this->recordInitialPetugasAssignment($laporan, $petugas, $adminId);

            return 'assigned';
        });

        if ($hasil !== 'assigned') {
            return back()->with('error', match ($hasil) {
                'invalid_status' => 'Petugas hanya dapat ditetapkan pada laporan berstatus Sedang Diproses.',
                'already_assigned' => 'Laporan ini sudah memiliki Petugas; assignment tidak diubah.',
                default => 'Petugas yang dipilih sudah tidak aktif. Silakan pilih Petugas aktif.',
            });
        }

        return redirect()
            ->route('laporan.show', $id)
            ->with('success', 'Petugas berhasil ditetapkan tanpa mengubah status atau riwayat laporan.');
    }

    public function transferPetugas(Request $request, int $id)
    {
        $validated = $request->validate([
            'assigned_petugas_id' => [
                'required',
                'integer',
                Rule::exists('user', 'id')->where(fn ($query) => $query
                    ->where('role', 'petugas')
                    ->where('is_active', true)),
            ],
        ]);

        $adminId = (int) $request->user()->id;
        $petugasBaruId = (int) $validated['assigned_petugas_id'];
        $hasil = DB::transaction(function () use ($id, $adminId, $petugasBaruId): string {
            $kondisiAwal = Laporan::query()->findOrFail($id);
            $petugasLamaIdAwal = $kondisiAwal->assigned_petugas_id === null
                ? null
                : (int) $kondisiAwal->assigned_petugas_id;
            $statusAwal = $kondisiAwal->status_penanganan;

            if ($petugasLamaIdAwal === null) {
                return 'unassigned';
            }

            if (! in_array($statusAwal, ['Sedang Diproses', 'Diproses'], true)) {
                return 'invalid_status';
            }

            $petugasIds = array_values(array_unique(array_filter(
                [$petugasLamaIdAwal, $petugasBaruId],
                static fn (?int $petugasId): bool => $petugasId !== null
            )));

            $petugasTerkunci = User::query()
                ->whereIn('id', $petugasIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(static fn (User $petugas): int => (int) $petugas->id);

            $laporan = Laporan::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();
            $petugasLamaId = $laporan->assigned_petugas_id === null
                ? null
                : (int) $laporan->assigned_petugas_id;

            if ($petugasLamaId !== $petugasLamaIdAwal
                || $laporan->status_penanganan !== $statusAwal) {
                return 'changed';
            }

            if ($petugasLamaId === null) {
                return 'unassigned';
            }

            if (! in_array($laporan->status_penanganan, ['Sedang Diproses', 'Diproses'], true)) {
                return 'invalid_status';
            }

            if ($petugasBaruId === $petugasLamaId) {
                return 'same_petugas';
            }

            $petugasLama = $petugasTerkunci->get($petugasLamaId);
            $petugasBaru = $petugasTerkunci->get($petugasBaruId);

            if (! $petugasLama || strtolower((string) $petugasLama->role) !== 'petugas') {
                return 'invalid_assignment';
            }

            if (! $petugasBaru
                || strtolower((string) $petugasBaru->role) !== 'petugas'
                || ! $petugasBaru->is_active) {
                return 'inactive_petugas';
            }

            $waktuPengalihan = now();
            $laporan->assigned_petugas_id = $petugasBaru->id;

            if (! $laporan->save()) {
                throw new \RuntimeException('Gagal menyimpan perubahan pengalihan Petugas.');
            }

            $this->closeActiveAssignmentPeriod(
                (int) $laporan->id_laporan,
                $petugasLamaId,
                $waktuPengalihan
            );
            $this->ensureActiveAssignmentPeriod(
                (int) $laporan->id_laporan,
                (int) $petugasBaru->id,
                self::ASSIGNMENT_PERIOD_NORMAL,
                $waktuPengalihan
            );

            if (! DB::table('riwayat_penugasan_petugas')->insert([
                'laporan_id' => $laporan->id_laporan,
                'petugas_lama_id' => $petugasLamaId,
                'petugas_baru_id' => $petugasBaru->id,
                'admin_id' => $adminId,
                'jenis_tindakan' => 'pengalihan',
                'waktu_kejadian' => $waktuPengalihan,
                'created_at' => $waktuPengalihan,
                'updated_at' => $waktuPengalihan,
            ])) {
                throw new \RuntimeException('Gagal mencatat riwayat pengalihan Petugas.');
            }

            $notificationBaru = new PengalihanPetugasNotification(
                (int) $laporan->id_laporan,
                $laporan->nomor_laporan,
                $waktuPengalihan->toIso8601String(),
                'received'
            );
            $notificationBaru->id = (string) \Illuminate\Support\Str::uuid();
            $petugasBaru->notify($notificationBaru);

            if (! $petugasBaru->notifications()->whereKey($notificationBaru->id)->exists()) {
                throw new \RuntimeException('Notifikasi pengalihan Petugas baru tidak tersimpan.');
            }

            $notificationLama = new PengalihanPetugasNotification(
                (int) $laporan->id_laporan,
                $laporan->nomor_laporan,
                $waktuPengalihan->toIso8601String(),
                'transferred'
            );
            $notificationLama->id = (string) \Illuminate\Support\Str::uuid();
            if ($notificationLama->id === $notificationBaru->id) {
                throw new \RuntimeException('ID notifikasi pengalihan Petugas harus berbeda.');
            }
            $petugasLama->notify($notificationLama);

            if (! $petugasLama->notifications()->whereKey($notificationLama->id)->exists()) {
                throw new \RuntimeException('Notifikasi pengalihan Petugas lama tidak tersimpan.');
            }

            return 'transferred';
        });

        if ($hasil !== 'transferred') {
            return back()
                ->with('error', match ($hasil) {
                    'changed' => 'Kondisi laporan atau penugasannya telah berubah. Muat ulang halaman sebelum mencoba lagi.',
                    'unassigned' => 'Laporan belum memiliki Petugas yang dapat dialihkan.',
                    'invalid_status' => 'Pengalihan hanya dapat dilakukan pada laporan berstatus Sedang Diproses atau Diproses.',
                    'same_petugas' => 'Petugas pengganti harus berbeda dari Petugas saat ini.',
                    'invalid_assignment' => 'Penugasan Petugas saat ini tidak valid.',
                    default => 'Petugas pengganti sudah tidak aktif atau bukan Petugas.',
                });
        }

        return redirect()
            ->route('laporan.show', $id)
            ->with('success', 'Laporan berhasil dialihkan kepada Petugas baru tanpa mengubah status atau riwayat status.');
    }

    private function ensureActiveAssignmentPeriod(
        int $laporanId,
        int $petugasId,
        string $source,
        ?\DateTimeInterface $waktuMulai = null
    ): int {
        $periods = DB::table('masa_penugasan_petugas')
            ->where('laporan_id', $laporanId)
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

            return (int) $period->id;
        }

        $waktuMulai = $waktuMulai ?? now();
        $periodId = DB::table('masa_penugasan_petugas')->insertGetId([
            'laporan_id' => $laporanId,
            'petugas_id' => $petugasId,
            'waktu_mulai_penugasan' => $waktuMulai,
            'waktu_akhir_penugasan' => null,
            'waktu_aktivitas_terakhir' => null,
            'sumber_pencatatan' => $source,
            'created_at' => $waktuMulai,
            'updated_at' => $waktuMulai,
        ]);

        if (! $periodId) {
            throw new \RuntimeException('Gagal mencatat masa penugasan Petugas.');
        }

        return (int) $periodId;
    }

    private function closeActiveAssignmentPeriod(
        int $laporanId,
        int $petugasId,
        \DateTimeInterface $waktuAkhir
    ): void {
        $periodId = $this->ensureActiveAssignmentPeriod(
            $laporanId,
            $petugasId,
            self::ASSIGNMENT_PERIOD_LEGACY,
            $waktuAkhir
        );

        $closed = DB::table('masa_penugasan_petugas')
            ->where('id', $periodId)
            ->whereNull('waktu_akhir_penugasan')
            ->update([
                'waktu_akhir_penugasan' => $waktuAkhir,
                'updated_at' => $waktuAkhir,
            ]);

        if ($closed !== 1) {
            throw new \RuntimeException('Gagal menutup masa penugasan Petugas sebelumnya.');
        }
    }

    private function recordInitialPetugasAssignment(
        Laporan $laporan,
        User $petugas,
        int $adminId
    ): void {
        $waktuPenugasan = now();

        if (! DB::table('riwayat_penugasan_petugas')->insert([
            'laporan_id' => $laporan->id_laporan,
            'petugas_lama_id' => null,
            'petugas_baru_id' => $petugas->id,
            'admin_id' => $adminId,
            'jenis_tindakan' => 'penugasan_awal',
            'waktu_kejadian' => $waktuPenugasan,
            'created_at' => $waktuPenugasan,
            'updated_at' => $waktuPenugasan,
        ])) {
            throw new \RuntimeException('Gagal mencatat riwayat penugasan awal Petugas.');
        }

        $notification = new PenugasanAwalPetugasNotification(
            (int) $laporan->id_laporan,
            $laporan->nomor_laporan,
            $waktuPenugasan->toIso8601String()
        );
        $notification->id = (string) \Illuminate\Support\Str::uuid();
        $petugas->notify($notification);

        if (! $notification->id
            || ! $petugas->notifications()->whereKey($notification->id)->exists()) {
            throw new \RuntimeException('Notifikasi penugasan Petugas tidak tersimpan.');
        }
    }

    /**
     * Halaman chat laporan untuk Petugas / Admin (Web).
     */
    public function chat(Request $request, int $id, ChatService $chat)
    {
        $laporan = Laporan::findOrFail($id);

        return view('laporan.chat', [
            'laporan' => $laporan,
            'chatContext' => $chat->context($request->user(), $laporan->id_laporan),
        ]);
    }

    /**
     * Sesi Firebase untuk halaman chat Petugas / Admin (Web).
     */
    public function chatSession(Request $request, int $id, ChatService $chat)
    {
        $laporan = Laporan::findOrFail($id);

        try {
            $data = $chat->session($request->user(), $laporan->id_laporan);
        } catch (FirebaseException $exception) {
            return response()
                ->json(['status' => 'error', 'message' => $exception->getMessage()], $exception->status)
                ->header('Cache-Control', 'private, no-store');
        }

        return response()
            ->json(['status' => 'success', 'data' => $data])
            ->header('Cache-Control', 'private, no-store');
    }
}
