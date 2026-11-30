<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atur Ulang Kata Sandi | Sahabat PPA</title>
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
                            pink: '#FF6B95',
                            header: '#FA5C83',
                            button: '#D82357',
                            buttonHover: '#B81A48',
                            text: '#BE2654',
                            border: '#F4B0C4',
                        }
                    }
                }
            }
        };
    </script>
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
</head>
<body class="flex min-h-screen items-center justify-center bg-[#fff7f9] p-4 text-slate-800 sm:p-8">
    <main class="my-auto w-full max-w-[760px]">
        <section class="overflow-hidden rounded-[24px] border border-rose-100 border-l-[5px] border-l-brand-button bg-white shadow-[0_16px_50px_rgba(177,38,77,0.08)] sm:rounded-[30px]">
            <div class="mx-auto max-w-[600px] px-6 py-8 sm:px-12 sm:py-12 lg:px-14 lg:py-14">
                <div class="mb-7">
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-button">Pemulihan Akun</p>
                    <h1 id="stepTitle" class="mt-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-[30px]">Atur Ulang Kata Sandi</h1>
                    <p id="stepDescription" class="mt-2 max-w-lg text-sm leading-6 text-slate-500">Masukkan email akun Anda untuk menerima kode OTP.</p>
                </div>

                <div id="feedback" role="status" aria-live="polite" class="mb-6 hidden items-start gap-3 rounded-xl border px-4 py-3.5 text-left text-sm">
                    <svg id="feedbackIcon" class="mt-0.5 h-5 w-5 shrink-0 text-emerald-700" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"></svg>
                    <span id="feedbackMessage"></span>
                </div>

                <form id="emailForm" class="space-y-5">
                    <div>
                        <label for="email" class="mb-2 block text-sm font-semibold text-slate-700">Alamat email</label>
                        <input id="email" name="email" type="email" autocomplete="email" required maxlength="255" placeholder="contoh@email.com"
                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3.5 text-sm text-slate-700 outline-none transition placeholder:text-slate-400 focus:border-brand-button focus:bg-white focus:ring-4 focus:ring-rose-100">
                    </div>
                    <button id="sendButton" type="submit" class="w-full rounded-xl bg-brand-button px-4 py-3.5 text-sm font-semibold text-white transition hover:bg-brand-buttonHover focus:outline-none focus:ring-4 focus:ring-rose-200 disabled:cursor-wait disabled:opacity-70">
                        Kirim Kode OTP
                    </button>
                    <a href="{{ route('pelapor.login') }}" class="block w-full text-center text-sm font-semibold text-brand-text transition hover:text-brand-buttonHover">
                        &larr; Kembali ke halaman masuk
                    </a>
                </form>

                <section id="otpSection" class="hidden">
                    <div class="mb-6">
                        <label class="mb-2 block text-sm font-semibold text-slate-700">Alamat email</label>
                        <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3.5 text-sm text-slate-700">
                            <svg class="h-5 w-5 shrink-0 text-brand-button" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                            <span id="sentEmail" class="break-all"></span>
                        </div>
                    </div>
                    <div class="mb-6">
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <label for="otp" class="block text-sm font-semibold text-slate-700">Kode verifikasi</label>
                            <span class="rounded-full bg-rose-50 px-3 py-1 text-[10px] font-bold tracking-wide text-brand-button">6 DIGIT</span>
                        </div>
                        <input id="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" aria-label="Kode verifikasi 6 digit"
                            placeholder="••••••"
                            class="w-full rounded-xl border border-slate-200 bg-white px-4 py-4 text-center font-mono text-2xl font-bold tracking-[0.65em] text-brand-text outline-none transition placeholder:font-sans placeholder:text-xl placeholder:font-normal placeholder:tracking-[0.4em] placeholder:text-rose-200 focus:border-brand-button focus:ring-4 focus:ring-rose-100">
                    </div>
                    <button id="verifyButton" type="button" class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-button px-4 py-3.5 text-sm font-bold text-white shadow-[0_8px_18px_rgba(216,35,87,0.16)] transition hover:bg-brand-buttonHover focus:outline-none focus:ring-4 focus:ring-rose-200 disabled:cursor-wait disabled:opacity-70">
                        Verifikasi dan lanjutkan
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-7-7 7 7-7 7"/></svg>
                    </button>
                    <div class="mt-3">
                        <button id="resendButton" type="button" disabled class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3.5 text-sm font-semibold text-slate-600 transition hover:border-rose-200 hover:bg-rose-50 hover:text-brand-text disabled:cursor-not-allowed disabled:opacity-60">Kirim ulang kode OTP</button>
                        <p id="countdown" class="mt-2 text-center text-xs text-slate-500"></p>
                    </div>
                    <button id="changeEmailButton" type="button" class="mt-4 text-sm font-semibold text-brand-text hover:text-brand-buttonHover">Ubah email</button>
                </section>

                <form id="resetForm" class="hidden space-y-4">
                    <div>
                        <label for="password" class="mb-1.5 block text-sm font-semibold text-brand-text">Kata Sandi Baru</label>
                        <div class="relative">
                            <input id="password" name="password" type="password" required minlength="6" autocomplete="new-password" placeholder="Minimal 6 karakter"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3.5 pr-12 text-sm text-slate-700 outline-none transition placeholder:text-slate-400 focus:border-brand-button focus:bg-white focus:ring-4 focus:ring-rose-100">
                            <button type="button" data-toggle-password="password" aria-label="Tampilkan kata sandi" class="absolute inset-y-0 right-3 flex items-center text-brand-text">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </button>
                        </div>
                    </div>
                    <div>
                        <label for="password_confirmation" class="mb-1.5 block text-sm font-semibold text-brand-text">Ulangi Kata Sandi Baru</label>
                        <div class="relative">
                            <input id="password_confirmation" name="password_confirmation" type="password" required minlength="6" autocomplete="new-password" placeholder="Ulangi kata sandi baru"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3.5 pr-12 text-sm text-slate-700 outline-none transition placeholder:text-slate-400 focus:border-brand-button focus:bg-white focus:ring-4 focus:ring-rose-100">
                            <button type="button" data-toggle-password="password_confirmation" aria-label="Tampilkan kata sandi" class="absolute inset-y-0 right-3 flex items-center text-brand-text">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </button>
                        </div>
                    </div>
                    <button id="resetButton" type="submit" class="w-full rounded-xl bg-brand-button px-4 py-3.5 text-sm font-semibold text-white transition hover:bg-brand-buttonHover focus:outline-none focus:ring-4 focus:ring-rose-200 disabled:cursor-wait disabled:opacity-70">
                        Simpan Kata Sandi Baru
                    </button>
                    <button id="backToOtpButton" type="button" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3.5 text-sm font-semibold text-slate-600 transition hover:border-rose-200 hover:bg-rose-50 hover:text-brand-text">
                        Kembali ke Kode OTP
                    </button>
                </form>

                <section id="successSection" class="hidden text-left">
                    <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                        <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m5 12 4 4L19 6"/></svg>
                    </div>
                    <p class="mb-5 text-sm leading-6 text-slate-600">Kata sandi berhasil diperbarui. Silakan masuk menggunakan kata sandi baru.</p>
                    <a href="{{ route('pelapor.login') }}" class="flex w-full items-center justify-center rounded-xl bg-brand-button px-4 py-3.5 text-sm font-semibold text-white transition hover:bg-brand-buttonHover">Kembali ke Masuk</a>
                </section>
            </div>
        </section>
        <p class="mt-5 text-center text-xs text-slate-400">SAPA PPA &middot; Sahabat Perempuan dan Anak</p>
    </main>

    <script>
        const emailForm = document.getElementById('emailForm');
        const otpSection = document.getElementById('otpSection');
        const resetForm = document.getElementById('resetForm');
        const successSection = document.getElementById('successSection');
        const feedback = document.getElementById('feedback');
        const title = document.getElementById('stepTitle');
        const description = document.getElementById('stepDescription');
        const emailInput = document.getElementById('email');
        const otpInput = document.getElementById('otp');
        const feedbackIcon = document.getElementById('feedbackIcon');
        const feedbackMessage = document.getElementById('feedbackMessage');
        let verifiedOtp = '';
        let countdownTimer;

        function showFeedback(message, isError = true) {
            feedbackMessage.textContent = message;
            feedbackIcon.classList.toggle('text-rose-600', isError);
            feedbackIcon.classList.toggle('text-emerald-700', !isError);
            feedbackIcon.innerHTML = isError
                ? '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.3 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.7 3.86a2 2 0 0 0-3.4 0z"/>'
                : '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m5 12 4 4L19 6"/>';
            feedback.className = `mb-6 flex items-start gap-3 rounded-xl border px-4 py-3.5 text-left text-sm ${
                isError
                    ? 'border-rose-200 bg-rose-50 text-rose-700'
                    : 'border-emerald-200 bg-emerald-50 text-emerald-800'
            }`;
        }

        function clearFeedback() {
            feedbackMessage.textContent = '';
            feedback.className = 'mb-6 hidden items-start gap-3 rounded-xl border px-4 py-3.5 text-left text-sm';
        }

        function showStep(step) {
            emailForm.classList.toggle('hidden', step !== 'email');
            otpSection.classList.toggle('hidden', step !== 'otp');
            resetForm.classList.toggle('hidden', step !== 'reset');
            successSection.classList.toggle('hidden', step !== 'success');
            clearFeedback();

            if (step === 'email') {
                title.textContent = 'Atur Ulang Kata Sandi';
                description.textContent = 'Masukkan email akun Anda untuk menerima kode OTP.';
            } else if (step === 'otp') {
                title.textContent = 'Masukkan kode OTP';
                description.textContent = 'Kode 6 digit berlaku selama 10 menit. Periksa juga folder spam jika email belum terlihat.';
                otpInput.focus();
            } else if (step === 'reset') {
                title.textContent = 'Atur Ulang Kata Sandi';
                description.textContent = 'Buat kata sandi baru untuk melindungi akun Anda.';
            } else {
                title.textContent = 'Kata Sandi Diperbarui';
                description.textContent = 'Proses reset kata sandi telah selesai.';
            }
        }

        async function postJson(endpoint, body) {
            const response = await fetch(`/api/forgot-password/${endpoint}`, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(body)
            });
            let payload;
            try {
                payload = await response.json();
            } catch (_) {
                throw new Error('Respons server tidak valid. Silakan coba lagi.');
            }
            if (!response.ok) {
                const errors = payload?.data?.errors;
                const firstError = errors && Object.values(errors).flat()[0];
                throw new Error(firstError || payload?.message || 'Permintaan gagal. Silakan coba lagi.');
            }
            return payload;
        }

        function startCountdown() {
            clearInterval(countdownTimer);
            let remaining = 60;
            const resendButton = document.getElementById('resendButton');
            const countdown = document.getElementById('countdown');
            resendButton.disabled = true;
            countdown.textContent = `Tersedia dalam ${remaining} detik`;
            countdownTimer = setInterval(() => {
                remaining -= 1;
                if (remaining <= 0) {
                    clearInterval(countdownTimer);
                    resendButton.disabled = false;
                    countdown.textContent = '';
                    return;
                }
                countdown.textContent = `Tersedia dalam ${remaining} detik`;
            }, 1000);
        }

        async function sendOtp(button) {
            clearFeedback();
            button.disabled = true;
            const originalText = button.textContent;
            button.textContent = 'Mengirim kode...';
            try {
                await postJson('send-otp', { email: emailInput.value.trim() });
                document.getElementById('sentEmail').textContent = emailInput.value.trim();
                otpInput.value = '';
                showStep('otp');
                startCountdown();
                showFeedback('Kode OTP telah dikirim ke email Anda.', false);
            } catch (error) {
                showFeedback(error.message);
            } finally {
                button.disabled = false;
                button.textContent = originalText;
            }
        }

        emailForm.addEventListener('submit', (event) => {
            event.preventDefault();
            if (emailForm.reportValidity()) sendOtp(document.getElementById('sendButton'));
        });

        otpInput.addEventListener('input', () => {
            otpInput.value = otpInput.value.replace(/\D/g, '').slice(0, 6);
        });

        document.getElementById('verifyButton').addEventListener('click', async (event) => {
            const button = event.currentTarget;
            const otp = otpInput.value;
            if (!/^\d{6}$/.test(otp)) {
                showFeedback('Masukkan 6 digit kode OTP.');
                return;
            }
            button.disabled = true;
            try {
                await postJson('verify-otp', { email: emailInput.value.trim(), otp });
                verifiedOtp = otp;
                showStep('reset');
            } catch (error) {
                showFeedback(error.message);
            } finally {
                button.disabled = false;
            }
        });

        document.getElementById('resendButton').addEventListener('click', (event) => {
            sendOtp(event.currentTarget);
        });
        document.getElementById('changeEmailButton').addEventListener('click', () => showStep('email'));
        document.getElementById('backToOtpButton').addEventListener('click', () => showStep('otp'));

        document.querySelectorAll('[data-toggle-password]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById(button.dataset.togglePassword);
                input.type = input.type === 'password' ? 'text' : 'password';
                button.setAttribute('aria-label', input.type === 'password' ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
            });
        });

        resetForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!resetForm.reportValidity()) return;
            const password = document.getElementById('password').value;
            const confirmation = document.getElementById('password_confirmation').value;
            if (password !== confirmation) {
                showFeedback('Konfirmasi kata sandi tidak cocok.');
                return;
            }

            const button = document.getElementById('resetButton');
            button.disabled = true;
            try {
                await postJson('reset', {
                    email: emailInput.value.trim(),
                    otp: verifiedOtp,
                    password,
                    password_confirmation: confirmation
                });
                showStep('success');
            } catch (error) {
                showFeedback(error.message);
            } finally {
                button.disabled = false;
            }
        });
    </script>
</body>
</html>