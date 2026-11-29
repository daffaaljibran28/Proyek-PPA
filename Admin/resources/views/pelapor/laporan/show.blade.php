@extends('pelapor.layout')
@section('title', 'Detail Pengaduan')
@section('content')
    {{-- Notifikasi jika chat belum tersedia --}}
    @if (session('error_chat'))
        <div class="mb-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">
            <svg class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/></svg>
            <span>{{ session('error_chat') }}</span>
        </div>
    @endif
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
        <div>
            <a href="{{ route('pelapor.laporan.index') }}"
               class="inline-flex items-center gap-2 text-sm font-semibold text-rose-700 transition hover:gap-3 hover:text-rose-800">
                <span class="grid h-9 w-9 place-items-center rounded-full border border-rose-100 bg-white shadow-sm">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7 7-7-7 7-7"/></svg>
                </span>
                Riwayat Pengaduan
            </a>

            <h1 class="mt-3 text-2xl font-bold">Detail Pengaduan</h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ $laporan->nomor_laporan }}
            </p>
        </div>

        <span class="w-fit rounded-full px-3 py-1.5 text-sm font-semibold
            {{ $laporan->status_penanganan === 'Selesai'
                ? 'bg-emerald-50 text-emerald-700'
                : ($laporan->status_penanganan === 'Sedang Diproses' || $laporan->status_penanganan === 'Diproses'
                    ? 'bg-blue-50 text-blue-700'
                    : ($laporan->status_penanganan === 'Ditolak'
                        ? 'bg-rose-50 text-rose-700'
                        : 'bg-amber-50 text-amber-700')) }}">
            {{ $laporan->status_penanganan }}
        </span>
    </div>

    <section class="mt-6 grid min-w-0 grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(18rem,22rem)]">

        {{-- INFORMASI KEJADIAN --}}
        <div class="min-w-0 rounded-xl border border-slate-200 bg-white p-5 sm:p-7">
            <h2 class="font-bold">Informasi Kejadian</h2>

            <dl class="mt-5 grid gap-x-6 gap-y-5 sm:grid-cols-2">

                <div class="min-w-0">
                    <dt class="text-xs text-slate-500">Kategori Kejadian</dt>
                    <dd class="mt-1 break-words text-sm font-semibold [overflow-wrap:anywhere]">
                        {{ $laporan->kategori }}
                    </dd>
                </div>

                <div class="min-w-0">
                    <dt class="text-xs text-slate-500">Melapor Sebagai</dt>
                    <dd class="mt-1 break-words text-sm font-semibold [overflow-wrap:anywhere]">
                        {{ $laporan->sebagai ?: '-' }}
                    </dd>
                </div>

                <div class="min-w-0">
                    <dt class="text-xs text-slate-500">Lokasi Kejadian</dt>
                    <dd class="mt-1 break-words text-sm font-semibold [overflow-wrap:anywhere]">
                        {{ $laporan->lokasi_kejadian ?: '-' }}
                    </dd>
                    @if($laporan->lokasi_kejadian)
                        <a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($laporan->lokasi_kejadian) }}" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-100">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                            Buka di Google Maps
                        </a>
                    @endif
                </div>

                {{-- TANGGAL KEJADIAN --}}
                <div>
                    <dt class="text-xs text-slate-500">Tanggal Kejadian</dt>
                    <dd class="mt-1 text-sm font-semibold">
                        {{ optional($laporan->tanggal_kejadian)->translatedFormat('d F Y') ?: '-' }}
                    </dd>
                </div>

                {{-- TANGGAL PENGIRIMAN (WIB) --}}
                <div>
                    <dt class="text-xs text-slate-500">Tanggal Pengiriman</dt>
                    <dd class="mt-1 text-sm font-semibold">
                        {{ optional($laporan->created_at)->translatedFormat('d F Y H:i') }} WIB
                    </dd>
                </div>
            </dl>

            {{-- PENJELASAN KEJADIAN --}}
            <div class="mt-6 min-w-0 border-t border-slate-100 pt-5">
                <h3 class="text-sm font-bold">Penjelasan Kejadian</h3>

                <p class="mt-2 min-w-0 whitespace-pre-wrap break-words rounded-lg bg-slate-50 p-4 text-sm leading-6 text-slate-700 [overflow-wrap:anywhere]">
                    {{ $laporan->kronologi ?: '-' }}
                </p>
            </div>

            {{-- BUKTI FOTO --}}
            @if ($laporan->bukti_lampiran)
                <div class="mt-5">
                    <h3 class="text-sm font-bold">Bukti Foto</h3>

                    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ($buktiFoto as $index => $path)
                            @if (str_starts_with($path, 'laporan/' . $laporan->id_laporan . '/'))

                                <a href="{{ route('pelapor.laporan.evidence', [$laporan->id_laporan, $index]) }}"
                                   target="_blank"
                                   rel="noopener">

                                    <img src="{{ route('pelapor.laporan.evidence', [$laporan->id_laporan, $index]) }}"
                                         alt="Bukti foto pengaduan"
                                         class="aspect-square w-full rounded-lg border border-slate-200 object-cover">
                                </a>

                            @else
                                <p class="break-all text-sm text-slate-600">
                                    {{ $path }}
                                </p>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        {{-- STATUS PENANGANAN --}}
        <aside class="min-w-0 w-full rounded-xl border border-slate-200 bg-white p-5 sm:p-6">

            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
                <h2 class="font-bold">Status Penanganan</h2>
                @if ($laporan->status_penanganan !== 'Ditolak')
                    @if (in_array($laporan->status_penanganan, ['Sedang Diproses', 'Diproses', 'Selesai']))
                        <a href="{{ route('pelapor.laporan.chat', $laporan->id_laporan) }}"
                           class="inline-flex items-center gap-1.5 rounded-lg bg-rose-500 px-3.5 py-2 text-xs font-bold text-white shadow-sm shadow-rose-200 transition hover:bg-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-200">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                            Chat Petugas
                        </a>
                    @else
                        <span title="Tersedia setelah laporan diverifikasi admin"
                              class="inline-flex items-center gap-1.5 rounded-lg bg-gray-100 px-3.5 py-2 text-xs font-bold text-gray-400 cursor-not-allowed select-none">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                            Chat Petugas
                        </span>
                    @endif
                @endif
            </div>

            {{-- Keterangan chat belum tersedia --}}
            @if ($laporan->status_penanganan === 'Menunggu Verifikasi')
                <p class="mt-3 flex items-center gap-1.5 text-xs text-amber-700">
                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z" clip-rule="evenodd"/></svg>
                    Fitur chat akan tersedia setelah laporan diverifikasi oleh admin.
                </p>
            @endif

            <ol class="mt-5 space-y-4 text-sm">

                @forelse ($laporan->riwayat_status ?? [] as $entry)

                    <li class="flex min-w-0 gap-3">

                        <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-rose-100 text-xs font-bold text-rose-700">
                            {{ $loop->iteration }}
                        </span>

                        <span class="min-w-0 break-words [overflow-wrap:anywhere]">

                            <strong class="block">
                                {{ $entry['status'] ?? 'Pembaruan' }}
                            </strong>

                            {{-- TANGGAL & JAM RIWAYAT STATUS (WIB) --}}
                            <time class="mt-0.5 block text-xs text-slate-500">
                                {{ !empty($entry['pada'])
                                    ? \Illuminate\Support\Carbon::parse($entry['pada'])->translatedFormat('d F Y H:i') . ' WIB'
                                    : '' }}

                                {{ !empty($entry['oleh']) ? ' · ' . $entry['oleh'] : '' }}
                            </time>

                            @if (!empty($entry['pesan']))
                                <span class="mt-2 block break-words rounded-lg bg-rose-50 p-3 text-sm leading-5 text-slate-700 [overflow-wrap:anywhere]">
                                    {{ $entry['pesan'] }}
                                </span>
                            @endif

                        </span>
                    </li>

                @empty

                    <li class="text-sm text-slate-600">
                        Status terkini: {{ $laporan->status_penanganan }}
                    </li>

                @endforelse

            </ol>

            {{-- PESAN PETUGAS --}}
            @if (
                $laporan->pesan_pelapor &&
                !collect($laporan->riwayat_status ?? [])->contains(
                    fn ($entry) => ($entry['pesan'] ?? null) === $laporan->pesan_pelapor
                )
            )
                <div class="mt-4 rounded-lg bg-rose-50 p-3 text-sm text-slate-700">
                    <p class="font-semibold">Pesan dari petugas</p>

                    <p class="mt-1">
                        {{ $laporan->pesan_pelapor }}
                    </p>
                </div>
            @endif

            {{-- TOMBOL EDIT --}}
            @if ($laporan->status_penanganan === 'Menunggu Verifikasi')

                <a href="{{ route('pelapor.laporan.edit', $laporan->id_laporan) }}"
                   class="mt-5 block rounded-lg border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold hover:bg-slate-50">
                    Edit Pengaduan
                </a>

            @else

                <p class="mt-5 border-t border-slate-100 pt-4 text-xs leading-5 text-slate-500">
                    Pengaduan hanya dapat diedit saat Menunggu Verifikasi.
                </p>

            @endif

        </aside>

    </section>
@endsection