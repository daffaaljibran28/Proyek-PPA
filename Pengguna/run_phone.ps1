# Menjalankan aplikasi SAPA di HP fisik lewat kabel USB.
#
# Kenapa perlu skrip ini?
# Aplikasi butuh alamat API Laravel. Kalau pakai IP Wi-Fi PC (mis. 192.168.1.72),
# HP harus tersambung ke Wi-Fi yang sama dan IP PC bisa berubah-ubah.
# Skrip ini memakai "adb reverse": port 8000 di HP diteruskan lewat kabel USB
# ke port 8000 di PC, jadi tetap jalan walau HP pakai data seluler / beda Wi-Fi.
#
# Syarat: backend Laravel sudah jalan di PC (folder Admin):
#   php artisan serve --host=0.0.0.0 --port=8000

$ErrorActionPreference = 'Stop'

$devices = adb devices | Select-String -Pattern "\sdevice$"
if (-not $devices) {
    Write-Host "HP tidak terdeteksi. Cek kabel USB dan izinkan USB debugging di HP." -ForegroundColor Red
    exit 1
}

Write-Host "Menyiapkan tunnel USB: HP 127.0.0.1:8000 -> PC 127.0.0.1:8000" -ForegroundColor Cyan
adb reverse tcp:8000 tcp:8000 | Out-Null

Write-Host "Menjalankan Flutter di HP..." -ForegroundColor Cyan
flutter run --dart-define=API_BASE_URL=http://127.0.0.1:8000/api @args
