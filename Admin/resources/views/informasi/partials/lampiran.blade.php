@php
    $lampiranSaatIni = isset($informasi)
        ? ($informasi->video_path ? 'video' : ($informasi->video_url ? 'video_url' : ($informasi->gambar ? 'gambar' : '')))
        : '';
    $lampiranTerpilih = old('lampiran_type', $lampiranSaatIni);
    $lampiranTerpilih = in_array($lampiranTerpilih, ['gambar', 'video_url', 'video'], true) ? $lampiranTerpilih : '';
    $videoUrlValue = old('video_url', '');
@endphp

<section data-attachment-form class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex items-start gap-3 border-b border-slate-100 bg-slate-50/70 px-4 py-4 sm:px-5">
        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-rose-100 text-rose-600">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path stroke-linecap="round" stroke-linejoin="round" d="m21 15-5-5L5 21"/></svg>
        </span>
        <div>
            <h2 class="text-sm font-bold text-slate-800">Lampiran Informasi <span class="font-normal text-slate-400">(Opsional)</span></h2>
            <p class="mt-1 text-xs leading-5 text-slate-500">Pilih satu saja: gambar/foto, tautan YouTube/Vimeo, atau file video.</p>
        </div>
    </div>

    <div class="space-y-4 p-4 sm:p-5">
        @error('lampiran')
            <p role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium leading-5 text-rose-700">{{ $message }}</p>
        @enderror

        @if (isset($informasi) && ($informasi->gambar || $informasi->video_url || $informasi->video_path))
            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                <p class="mb-2 text-xs font-semibold text-slate-700">Lampiran saat ini</p>
                @if ($informasi->video_path)
                    <video controls playsinline preload="metadata" class="aspect-video max-h-64 w-full rounded-lg bg-black object-contain">
                        <source src="{{ url('/storage/' . $informasi->video_path) }}" type="{{ str_ends_with(strtolower($informasi->video_path), '.webm') ? 'video/webm' : 'video/mp4' }}">
                        Browser Anda tidak mendukung pemutaran video.
                    </video>
                @elseif ($embedUrl = \App\Support\InformationVideo::embedUrl($informasi->video_url))
                    <div class="aspect-video max-w-xl overflow-hidden rounded-lg bg-black">
                        <iframe src="{{ $embedUrl }}" title="Video lampiran saat ini" class="h-full w-full" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>
                    </div>
                @elseif ($informasi->gambar)
                    <img src="{{ asset('storage/' . $informasi->gambar) }}" alt="Gambar lampiran saat ini" class="max-h-64 rounded-lg object-contain">
                @endif
                <label class="mt-3 inline-flex cursor-pointer items-center gap-2 rounded-lg border border-rose-100 bg-white px-3 py-2 text-xs font-medium text-slate-600 transition hover:bg-rose-50">
                    <input type="checkbox" name="hapus_lampiran" value="1" {{ old('hapus_lampiran') ? 'checked' : '' }} class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                    Hapus lampiran saat ini
                </label>
            </div>
        @endif

        <div class="grid gap-2 sm:grid-cols-3" role="radiogroup" aria-label="Pilih satu jenis lampiran">
            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-3 text-xs font-semibold text-slate-700 transition hover:border-rose-200 has-[:checked]:border-rose-300 has-[:checked]:bg-rose-50 has-[:checked]:text-rose-700">
                <input type="radio" name="lampiran_type" value="gambar" data-attachment-choice {{ $lampiranTerpilih === 'gambar' ? 'checked' : '' }} class="border-slate-300 text-rose-600 focus:ring-rose-500">
                Gambar / Foto
            </label>
            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-3 text-xs font-semibold text-slate-700 transition hover:border-rose-200 has-[:checked]:border-rose-300 has-[:checked]:bg-rose-50 has-[:checked]:text-rose-700">
                <input type="radio" name="lampiran_type" value="video_url" data-attachment-choice {{ $lampiranTerpilih === 'video_url' ? 'checked' : '' }} class="border-slate-300 text-rose-600 focus:ring-rose-500">
                Tautan YouTube / Vimeo
            </label>
            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-3 text-xs font-semibold text-slate-700 transition hover:border-rose-200 has-[:checked]:border-rose-300 has-[:checked]:bg-rose-50 has-[:checked]:text-rose-700">
                <input type="radio" name="lampiran_type" value="video" data-attachment-choice {{ $lampiranTerpilih === 'video' ? 'checked' : '' }} class="border-slate-300 text-rose-600 focus:ring-rose-500">
                File Video
            </label>
        </div>

        <p data-attachment-warning role="status" hidden class="rounded-lg bg-amber-50 px-3 py-2 text-xs leading-5 text-amber-800"></p>

        <p data-attachment-prompt {{ $lampiranTerpilih ? 'hidden' : '' }} class="rounded-lg bg-slate-50 px-3 py-3 text-xs leading-5 text-slate-500">
            Pilih salah satu opsi lampiran di atas untuk menampilkan formulirnya.
        </p>

        <div data-attachment-panel="gambar" {{ $lampiranTerpilih !== 'gambar' ? 'hidden' : '' }}>
            <label for="gambar" class="mb-1.5 block text-sm font-semibold text-slate-700">Lampirkan Gambar / Foto</label>
            <input type="file" id="gambar" name="gambar" accept=".jpg,.jpeg,.png,image/jpeg,image/png" {{ $lampiranTerpilih !== 'gambar' ? 'disabled' : '' }}
                class="block w-full cursor-pointer rounded-xl border border-slate-200 bg-white text-sm text-slate-500 shadow-sm transition file:mr-4 file:cursor-pointer file:border-0 file:bg-rose-50 file:px-4 file:py-3 file:text-sm file:font-semibold file:text-rose-700 hover:border-rose-200 hover:file:bg-rose-100 focus:outline-none focus:ring-2 focus:ring-rose-100">
            <p class="mt-2 text-xs text-slate-500">JPG, JPEG, atau PNG · Maksimal 5 MB</p>
            @error('gambar')<p class="mt-2 text-xs font-medium text-rose-600">{{ $message }}</p>@enderror
        </div>

        <div data-attachment-panel="video_url" {{ $lampiranTerpilih !== 'video_url' ? 'hidden' : '' }}>
            <label for="video_url" class="mb-1.5 block text-sm font-semibold text-slate-700">Tautan YouTube / Vimeo</label>
            <input type="url" id="video_url" name="video_url" value="{{ $videoUrlValue }}" placeholder="https://www.youtube.com/watch?v=..." {{ $lampiranTerpilih !== 'video_url' ? 'disabled' : '' }}
                class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition placeholder:text-slate-400 hover:border-rose-200 focus:border-rose-500 focus:ring-2 focus:ring-rose-100">
            <p class="mt-2 text-xs text-slate-500">{{ $lampiranSaatIni === 'video_url' ? 'Masukkan tautan baru jika ingin mengganti video saat ini.' : 'Masukkan satu tautan video YouTube atau Vimeo.' }}</p>
            @error('video_url')<p class="mt-2 text-xs font-medium text-rose-600">{{ $message }}</p>@enderror
        </div>

        <div data-attachment-panel="video" {{ $lampiranTerpilih !== 'video' ? 'hidden' : '' }}>
            <label for="video" class="mb-1.5 block text-sm font-semibold text-slate-700">Lampirkan File Video</label>
            <input type="file" id="video" name="video" accept=".mp4,.webm,video/mp4,video/webm" {{ $lampiranTerpilih !== 'video' ? 'disabled' : '' }}
                class="block w-full cursor-pointer rounded-xl border border-slate-200 bg-white text-sm text-slate-500 shadow-sm transition file:mr-4 file:cursor-pointer file:border-0 file:bg-rose-50 file:px-4 file:py-3 file:text-sm file:font-semibold file:text-rose-700 hover:border-rose-200 hover:file:bg-rose-100 focus:outline-none focus:ring-2 focus:ring-rose-100">
            <p class="mt-2 text-xs text-slate-500">MP4 atau WebM · Maksimal 50 MB</p>
            @error('video')<p class="mt-2 text-xs font-medium text-rose-600">{{ $message }}</p>@enderror
        </div>

        <p class="text-xs leading-5 text-slate-500">Hanya satu jenis lampiran yang dapat digunakan. Jika memilih jenis lain, lampiran sebelumnya tidak akan ikut disimpan.</p>
    </div>
</section>

<script>
    document.querySelectorAll('[data-attachment-form]').forEach((form) => {
        const choices = form.querySelectorAll('[data-attachment-choice]');
        const panels = form.querySelectorAll('[data-attachment-panel]');
        const warning = form.querySelector('[data-attachment-warning]');
        const prompt = form.querySelector('[data-attachment-prompt]');
        let selectedType = form.querySelector('[data-attachment-choice]:checked')?.value || '';

        const updatePanels = (type) => {
            panels.forEach((panel) => {
                const active = panel.dataset.attachmentPanel === type;
                panel.hidden = !active;
                panel.querySelectorAll('input').forEach((input) => {
                    input.disabled = !active;
                });
            });
            prompt.hidden = Boolean(type);
        };

        updatePanels(selectedType);

        choices.forEach((choice) => {
            choice.addEventListener('change', () => {
                if (!choice.checked) return;

                if (selectedType && selectedType !== choice.value) {
                    const previousPanel = form.querySelector(`[data-attachment-panel="${selectedType}"]`);
                    const previousInput = previousPanel?.querySelector('input');
                    const hasPreviousValue = previousInput?.type === 'file'
                        ? previousInput.files.length > 0
                        : Boolean(previousInput?.value.trim());

                    if (hasPreviousValue) {
                        warning.textContent = 'Jenis lampiran diubah. Lampiran pada pilihan sebelumnya tidak akan ikut disimpan.';
                        warning.hidden = false;
                    } else {
                        warning.hidden = true;
                    }
                } else {
                    warning.hidden = true;
                }

                selectedType = choice.value;
                updatePanels(selectedType);
            });
        });
    });
</script>
