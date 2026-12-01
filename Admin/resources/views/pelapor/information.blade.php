@extends('pelapor.layout')

@section('title', 'Informasi & Edukasi')

@section('content')
    <div class="space-y-6 max-w-5xl mx-auto">
        <!-- Header Halaman Pelapor -->
        <div>
            <h2 class="text-2xl font-bold text-rose-600 tracking-tight">Informasi & Edukasi</h2>
            <p class="text-xs text-slate-500 font-medium mt-0.5">Pusat informasi, artikel, dan edukasi seputar perlindungan dan pencegahan kekerasan.</p>
        </div>

        <!-- Daftar Informasi / Artikel (Card Berita 2 Kolom) -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-start">
            @forelse($informasis as $item)
            <article data-information-card class="group flex cursor-pointer flex-col overflow-hidden rounded-3xl border border-pink-100/70 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg">
                @php($videoEmbedUrl = \App\Support\InformationVideo::embedUrl($item->video_url))
                <div class="relative w-full overflow-hidden bg-gradient-to-br from-rose-100 to-pink-50 {{ $videoEmbedUrl || $item->video_path ? 'aspect-video' : 'h-44' }}">
                    @if($item->video_path)
                        <video controls playsinline preload="metadata" class="absolute inset-0 h-full w-full bg-black object-contain">
                            <source src="{{ url('/storage/' . $item->video_path) }}" type="{{ str_ends_with(strtolower($item->video_path), '.webm') ? 'video/webm' : 'video/mp4' }}">
                            Browser Anda tidak mendukung pemutaran video.
                        </video>
                    @elseif($videoEmbedUrl)
                        <iframe src="{{ $videoEmbedUrl }}" title="Video edukasi: {{ $item->judul }}" class="absolute inset-0 h-full w-full" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen loading="lazy"></iframe>
                    @elseif($item->gambar)
                        <img src="{{ asset('storage/' . $item->gambar) }}" alt="{{ $item->judul }}"
                             class="h-full w-full object-cover object-center transition duration-300 group-hover:scale-105">
                    @else
                        <div class="flex h-full w-full items-center justify-center">
                            <svg class="h-12 w-12 text-rose-600" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path fill="currentColor" d="M2.5 5.4c3.6-.7 6.8-.2 9.5 1.6v13c-2.7-1.8-5.9-2.3-9.5-1.6v-13Zm19 0c-3.6-.7-6.8-.2-9.5 1.6v13c2.7-1.8 5.9-2.3 9.5-1.6v-13Z"/>
                                <path d="M12 7v12.7M5.2 8.5c1.7-.2 3.2 0 4.7.7m-4.7 2c1.7-.2 3.2 0 4.7.7m4.2-3.4c1.5-.7 3-.9 4.7-.7m-4.7 2.7c1.5-.7 3-.9 4.7-.7" stroke="white" stroke-width="1.2" stroke-linecap="round"/>
                            </svg>
                        </div>
                    @endif

                    <!-- Badge Tanggal Publish -->
                    <span class="absolute left-3 top-3 inline-flex items-center gap-1 rounded-full bg-white/95 px-3 py-1 text-[11px] font-semibold text-rose-600 shadow-sm backdrop-blur">
                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/>
                        </svg>
                        {{ $item->tanggal_publish ? \Carbon\Carbon::parse($item->tanggal_publish)->translatedFormat('d M Y') : '-' }}
                    </span>
                </div>

                <!-- Isi Kartu -->
                <div class="flex flex-1 flex-col gap-2 p-5">
                    <h3 class="text-sm font-bold leading-snug text-gray-900 line-clamp-2">{{ $item->judul }}</h3>

                    <p class="text-xs text-slate-600 leading-relaxed whitespace-pre-line break-words line-clamp-3">
                        {{ $item->konten }}
                    </p>

                    <div class="mt-auto pt-2">
                        <button type="button" data-open-information class="inline-flex items-center gap-1 text-xs font-bold text-rose-600 hover:text-rose-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-300">
                            Baca Selengkapnya
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <dialog aria-labelledby="information-title-{{ $loop->index }}" class="w-[min(48rem,calc(100%-2rem))] max-h-[90vh] overflow-hidden rounded-2xl border-0 p-0 shadow-2xl backdrop:bg-slate-900/60">
                    <div class="flex max-h-[90vh] flex-col bg-white">
                        <div class="sticky top-0 z-10 shrink-0 border-b border-slate-100 bg-white px-4 py-3 sm:px-6">
                            <button type="button" data-close-information class="inline-flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-semibold text-slate-600 transition hover:bg-rose-50 hover:text-rose-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-300">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7 7-7-7 7-7"/></svg>
                                Kembali
                            </button>
                        </div>
                        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-8 sm:py-7">
                            <p class="text-xs font-semibold text-rose-600">{{ $item->tanggal_publish ? \Carbon\Carbon::parse($item->tanggal_publish)->translatedFormat('d M Y') : '-' }}</p>
                            <h2 id="information-title-{{ $loop->index }}" class="mt-2 text-xl font-bold leading-snug text-gray-900 sm:text-2xl">{{ $item->judul }}</h2>
                            @if ($item->gambar)
                                <img src="{{ asset('storage/' . $item->gambar) }}" alt="{{ $item->judul }}" loading="lazy" class="mt-5 max-h-[55vh] w-full rounded-xl bg-slate-50 object-contain">
                            @endif
                            <div class="mt-5 whitespace-pre-line break-words text-sm leading-7 text-slate-600">{{ $item->konten }}</div>
                        </div>
                    </div>
                </dialog>
            </article>
            @empty
            <!-- Kosong -->
            <div class="md:col-span-2 bg-white p-10 rounded-3xl border border-pink-100/70 text-center space-y-2">
                <div class="text-3xl">📭</div>
                <p class="text-xs font-bold text-slate-700">Belum ada informasi atau edukasi.</p>
                <p class="text-[11px] text-slate-400">Informasi terbaru akan segera dibagikan oleh admin.</p>
            </div>
            @endforelse
        </div>
    </div>

    <script>
        document.querySelectorAll('[data-information-card]').forEach((card) => {
            const dialog = card.querySelector('dialog');
            const openButton = card.querySelector('[data-open-information]');
            const closeButton = card.querySelector('[data-close-information]');

            const openDialog = () => {
                if (!dialog.open) dialog.showModal();
            };

            card.addEventListener('click', (event) => {
                if (dialog.open || event.target.closest('button, a, video, iframe, input, summary')) return;
                openDialog();
            });

            openButton.addEventListener('click', openDialog);
            closeButton.addEventListener('click', () => dialog.close());
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog) dialog.close();
            });
        });
    </script>
@endsection
