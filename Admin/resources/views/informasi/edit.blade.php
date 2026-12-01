@extends('layouts.admin')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-slate-800 tracking-tight">Edit Informasi & Edukasi</h1>
        <a href="{{ route('admin.informasi.index') }}" class="text-sm font-medium text-slate-500 hover:text-rose-600 transition">Kembali</a>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 sm:p-8">
        <form action="{{ route('admin.informasi.update', $informasi->id) }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @method('PUT')

            <div>
                <label for="judul" class="block text-sm font-semibold text-slate-700 mb-1.5">Judul Informasi</label>
                <input type="text" id="judul" name="judul" value="{{ old('judul', $informasi->judul) }}" required placeholder="Masukkan judul informasi..."
                    class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm text-slate-700 outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100 transition">
                @error('judul')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="status" class="block text-sm font-semibold text-slate-700 mb-1.5">Status Publikasi</label>
                    <select id="status" name="status" required class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm text-slate-700 outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100 transition">
                        <option value="draf" {{ old('status', $informasi->status) == 'draf' ? 'selected' : '' }}>Draf (Simpan Saja)</option>
                        <option value="published" {{ old('status', $informasi->status) == 'published' ? 'selected' : '' }}>Published (Tampilkan ke Publik)</option>
                    </select>
                </div>

                <div>
                    <label for="tanggal_publish" class="block text-sm font-semibold text-slate-700 mb-1.5">Tanggal Publish</label>
                    <input type="date" id="tanggal_publish" name="tanggal_publish" value="{{ old('tanggal_publish', $informasi->tanggal_publish) }}" required
                        class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm text-slate-700 outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100 transition">
                </div>
            </div>

            <div>
                <label for="konten" class="block text-sm font-semibold text-slate-700 mb-1.5">Isi Konten / Deskripsi</label>
                <textarea id="konten" name="konten" rows="6" required placeholder="Tuliskan isi informasi atau edukasi di sini..."
                    class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm text-slate-700 outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100 transition">{{ old('konten', $informasi->konten) }}</textarea>
                @error('konten')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>

            @include('informasi.partials.lampiran', ['informasi' => $informasi])

            <div class="pt-4 flex justify-end gap-3">
                <a href="{{ route('admin.informasi.index') }}" class="px-5 py-3 rounded-xl border border-slate-200 text-sm font-semibold text-slate-600 hover:bg-slate-50 transition">Batal</a>
                <button type="submit" class="px-5 py-3 rounded-xl bg-rose-600 text-sm font-semibold text-white shadow-md shadow-rose-200 hover:bg-rose-700 transition">Perbarui Informasi</button>
            </div>
        </form>
    </div>
</div>
@endsection