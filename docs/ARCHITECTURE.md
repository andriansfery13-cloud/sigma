# Arsitektur dan keputusan
Laravel 13.50, PHP 8.4.18, Inertia 3, Vue 3, TypeScript, Tailwind, ECharts. [Catatan rilis Laravel](https://laravel.com/docs/13.x/releases). Controller Workspace memeriksa sesi, keanggotaan, verifikasi dan izin Spatie teams. GET halaman Inertia membaca data instansi. POST /switch mengganti instansi dan POST /action/{action} menjalankan mutasi tervalidasi dalam transaksi. Rute lengkap dapat dilihat melalui php artisan route:list. GET /export menggunakan kalkulasi yang sama dengan dasbor.

## ADR 01 · Penyimpanan lokal
SQLite agar demo berjalan tanpa kredensial server. Organizations, memberships, users dan tabel izin bersifat relasional. Records menggabungkan entitas simulasi dengan ULID, organization_id, kind, status, account, data JSON dan due UTC. Versi disimpan sebagai baris terpisah. Nama kategori pada komentar merupakan snapshot. Untuk produksi pisahkan tabel per blueprint, gunakan FK lintas entitas dengan organisasi, penguncian MySQL dan indeks terukur.

## ADR 02 · Eksekusi
Scheduler menjalankan Publisher dan Warning tiap menit. Publikasi simulasi memeriksa ulang status di dalam transaksi. Belum ada efek samping eksternal. Laporan dibuat sinkron. Redis dan Horizon belum diaktifkan untuk eksekusi, dasbor Horizon diblokir. Media di disk privat lokal. Komponen Vue khusus memakai Tailwind dan CSS, belum shadcn-vue. Satu akun per platform per instansi. Tidak ada adapter live.
