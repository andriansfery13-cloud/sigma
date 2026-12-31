# SIGMA — Sistem Intelijen dan Monitoring Media Digital

Versi lokal DEMO. Gunakan data simulasi saja. Aplikasi tidak mengirim konten atau balasan ke jejaring sosial.

## Mulai di Mac ini
1. Klik dua kali **Mulai SIGMA.command**. Biarkan Terminal terbuka selama menggunakan aplikasi. Bila diperlukan buka http://127.0.0.1:8127.
2. Masuk dengan org_admin@sigma.test. Kata sandi acak tersimpan di storage/demo-password.txt. Akun editor, reviewer, viewer dan opd_officer memakai domain dan kata sandi demo yang sama.
3. Di Diskominfo, buat draf di Studio Konten. Buka draf, ajukan tinjauan, setujui, lalu jadwalkan beberapa menit ke depan dalam WIB. Muat ulang Publikasi setelah jadwal lewat. Scheduler berjalan setiap menit.
4. Di Kotak Masuk, buka komentar, pilih prioritas lalu buat tiket. Di Pengaduan lakukan verifikasi, penugasan OPD, proses dan penyelesaian. Buka Laporan untuk mengunduh ringkasan.
5. Humas adalah instansi kosong. Hubungkan akun DEMO melalui Administrasi. Data Diskominfo tetap terpisah.

Hentikan server dengan Ctrl+C di Terminal peluncur. Jangan membagikan .env, database, folder storage atau sandi.

## Instalasi baru dari kode sumber
PHP 8.4 dengan SQLite, GD, ZIP, XML, pcntl, Composer 2, Node 22.22 dan npm. Jalankan hanya pada direktori baru tanpa .env atau basis data lama.

```sh
composer install
npm ci
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php -r 'file_put_contents("storage/demo-password.txt",bin2hex(random_bytes(9))); chmod("storage/demo-password.txt",0600);'
php artisan migrate --seed
npm run build
php artisan test
php artisan serve --host=127.0.0.1 --port=8127
```

Di Terminal kedua jalankan php artisan schedule:work. Uji antarmuka dengan node tests/browser/smoke.mjs saat Chrome dan server tersedia pada data awal. Lihat docs/PROGRESS.md untuk batasan dan langkah lanjutan.
