<x-app-layout>
    <div class="mb-6 flex items-center gap-3">
        <a href="{{ route('admin.petugas.index') }}" aria-label="Kembali ke daftar Petugas" title="Kembali ke daftar Petugas" class="grid h-10 w-10 place-items-center rounded-full border border-gray-200 bg-white text-gray-600 shadow-sm transition hover:-translate-x-0.5 hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7 7-7-7 7-7"/></svg>
        </a>
        <h2 class="text-xl font-bold text-rose-600">Profil & Riwayat Petugas</h2>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="h-fit rounded-2xl border border-rose-100 bg-white p-6 shadow-sm">
            <div class="mb-4 flex items-center gap-4 border-b pb-4">
                <div class="flex h-14 w-14 items-center justify-center rounded-full bg-rose-500 text-lg font-bold uppercase text-white shadow-sm">
                    {{ substr($petugas->name ?? 'P', 0, 2) }}
                </div>
                <div>
                    <h3 class="text-base font-bold text-gray-800">{{ $petugas->name }}</h3>
                    <span class="rounded-md px-2 py-0.5 text-xs font-semibold {{ $petugas->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600' }}">
                        {{ $petugas->is_active ? 'Akun Aktif' : 'Akun Nonaktif' }}
                    </span>
                </div>
            </div>

            <div class="space-y-4 text-xs">
                <div>
                    <p class="text-gray-400">Email</p>
                    <p class="font-semibold text-gray-700">{{ $petugas->email ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-gray-400">No. ID Card</p>
                    <p class="font-semibold text-gray-700">{{ $petugas->no_id_card ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-gray-400">Tanggal Terdaftar</p>
                    <p class="font-semibold text-gray-700">{{ optional($petugas->created_at)->format('d F Y, H:i') ?? '-' }}</p>
                </div>
                <div class="border-t border-gray-100 pt-2">
                    <p class="text-gray-400">Total Laporan Ditugaskan</p>
                    <p class="mt-0.5 text-sm font-bold text-rose-600">{{ $laporans->total() }} Laporan</p>
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded-2xl border border-rose-100 bg-white p-6 shadow-sm lg:col-span-2">
            <h3 class="mb-4 border-b pb-2 font-bold text-rose-600">Riwayat Laporan {{ $petugas->name }}</h3>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left">
                    <thead>
                        <tr class="border-b border-rose-100 bg-rose-50/50 text-xs font-bold uppercase text-gray-500">
                            <th class="whitespace-nowrap px-4 py-3">No Laporan</th>
                            <th class="whitespace-nowrap px-4 py-3">Kategori</th>
                            <th class="whitespace-nowrap px-4 py-3">Tanggal</th>
                            <th class="whitespace-nowrap px-4 py-3 text-center">Status</th>
                            <th class="whitespace-nowrap px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-xs">
                        @forelse ($laporans as $item)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-4 font-bold text-rose-600">{{ $item->nomor_laporan }}</td>
                                <td class="whitespace-nowrap px-4 py-4 font-semibold text-gray-800">{{ $item->kategori }}</td>
                                <td class="whitespace-nowrap px-4 py-4 text-gray-500">{{ optional($item->created_at)->format('d M Y') ?? '-' }}</td>
                                <td class="whitespace-nowrap px-4 py-4 text-center">
                                    @if ($item->status_penanganan === 'Menunggu Verifikasi')
                                        <span class="inline-block rounded-full bg-amber-50 px-3 py-1 font-bold text-amber-600">Menunggu Verifikasi</span>
                                    @elseif (in_array($item->status_penanganan, ['Sedang Diproses', 'Diproses'], true))
                                        <span class="inline-block rounded-full bg-blue-50 px-3 py-1 font-bold text-blue-600">{{ $item->status_penanganan }}</span>
                                    @elseif ($item->status_penanganan === 'Selesai')
                                        <span class="inline-block rounded-full bg-emerald-50 px-3 py-1 font-bold text-emerald-600">Selesai</span>
                                    @elseif ($item->status_penanganan === 'Ditolak')
                                        <span class="inline-block rounded-full bg-rose-50 px-3 py-1 font-bold text-rose-600">Ditolak</span>
                                    @else
                                        <span class="inline-block rounded-full bg-gray-100 px-3 py-1 font-bold text-gray-600">{{ $item->status_penanganan ?? '-' }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-center">
                                    <a href="{{ route('laporan.show', $item->id_laporan) }}" class="inline-block rounded-lg bg-rose-500 px-3 py-1.5 font-bold text-white shadow-sm transition hover:bg-rose-600">
                                        Lihat Kasus
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-gray-400">Petugas ini belum memiliki riwayat laporan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">
                {{ $laporans->links() }}
            </div>
        </div>
    </div>
</x-app-layout>
