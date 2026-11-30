<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#fff7f9">
    <title>Verifikasi Email | Sahabat PPA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Plus Jakarta Sans', 'sans-serif'] },
                    colors: {
                        brand: {
                            button: '#D82357',
                            buttonHover: '#B81A48',
                            text: '#BE2654',
                            border: '#F4B0C4'
                        }
                    }
                }
            }
        };
    </script>
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
</head>
<body class="flex min-h-screen items-center justify-center bg-[#fff7f9] p-4 text-slate-800 sm:p-8">
    <main class="w-full max-w-[760px]">
        <section class="overflow-hidden rounded-[24px] border border-rose-100 border-l-[5px] border-l-brand-button bg-white shadow-[0_16px_50px_rgba(177,38,77,0.08)] sm:rounded-[30px]">
            <div class="mx-auto max-w-[600px] px-6 py-8 sm:px-12 sm:py-12 lg:px-14 lg:py-14">
                <div class="mb-7">
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-button">Verifikasi Email</p>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-[30px]">Masukkan kode OTP</h1>
                    <p class="mt-2 max-w-lg text-sm leading-6 text-slate-500">
                        Kode 6 digit berlaku selama <strong class="font-semibold text-slate-700">10 menit</strong>. Periksa folder spam jika email belum terlihat.
                    </p>
                </div>

                @if (session('status'))
                    <div role="status" aria-live="polite" class="mb-6 flex gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-sm leading-5 text-emerald-800">
                        <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m5 12 4 4L19 6"/>
                        </svg>
                        <span>{{ session('status') }}</span>
                    </div>
                @endif
                @if ($errors->any())
                    <div role="alert" aria-live="assertive" class="mb-6 flex gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3.5 text-sm leading-5 text-rose-700">
                        <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.3 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.7 3.86a2 2 0 0 0-3.4 0z"/>
                        </svg>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                <form method="POST" action="{{ route('pelapor.email-verification.verify') }}" class="space-y-5">
                    @csrf
                    <div>
                        <label for="email" class="mb-2 block text-sm font-semibold text-slate-700">Alamat email</label>
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-brand-button" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="email" maxlength="255" required
                                placeholder="nama@email.com"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 py-3.5 pl-12 pr-4 text-sm text-slate-700 outline-none transition placeholder:text-slate-400 focus:border-brand-button focus:bg-white focus:ring-4 focus:ring-rose-100">
                        </div>
                        @error('email')<p class="mt-1.5 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="otp" class="mb-2 block text-sm font-semibold text-slate-700">Kode verifikasi</label>
                        <input id="otp" name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required
                            placeholder="••••••"
                            class="w-full rounded-xl border border-slate-200 bg-white px-4 py-4 text-center font-mono text-2xl font-bold tracking-[0.65em] text-brand-text outline-none transition placeholder:font-sans placeholder:text-xl placeholder:font-normal placeholder:tracking-[0.4em] placeholder:text-rose-200 focus:border-brand-button focus:ring-4 focus:ring-rose-100">
                        @error('otp')<p class="mt-1.5 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="space-y-3 pt-1">
                        <button type="submit" class="w-full rounded-xl bg-brand-button px-4 py-3.5 text-sm font-bold text-white transition hover:bg-brand-buttonHover focus:outline-none focus:ring-4 focus:ring-rose-200">
                            Verifikasi Email
                        </button>
                        <button type="submit" formaction="{{ route('pelapor.email-verification.resend') }}" formnovalidate
                            class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3.5 text-sm font-semibold text-slate-600 transition hover:border-rose-200 hover:bg-rose-50 hover:text-brand-text focus:outline-none focus:ring-4 focus:ring-rose-100">
                            Kirim ulang kode OTP
                        </button>
                    </div>
                </form>

                <div class="mt-7 border-t border-slate-100 pt-5">
                    <a href="{{ route('pelapor.login') }}" class="text-sm font-semibold text-brand-text transition hover:text-brand-buttonHover">
                        &larr; Kembali ke halaman masuk
                    </a>
                </div>
            </div>
        </section>
        <p class="mt-5 text-center text-xs text-slate-400">SAPA PPA &middot; Sahabat Perempuan dan Anak</p>
    </main>
</body>
</html>
