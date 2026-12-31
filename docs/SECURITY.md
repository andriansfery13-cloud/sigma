# Batas keamanan
Hanya localhost dan data simulasi. Session web, CSRF Laravel, throttle, rotasi sesi, kontrol role per instansi, URL media bertanda tangan 30 menit dengan pengecekan keanggotaan ulang. Unggahan dibatasi MIME, ukuran, dan konfirmasi hak. Tidak ada pemindaian malware atau pemeriksaan durasi. Sandi demo lokal bersama tidak sesuai untuk akun sungguhan.

Ancaman utama meliputi IDOR, pemalsuan webhook, token bocor, unggahan berbahaya, injeksi prompt dan publikasi ganda. Akses provider tetap tutup. Sebelum staging tambahkan MFA, reset sandi, CSP, HTTPS, cookie aman, pemisahan tugas, enkripsi rahasia, rotasi, TTL dan audit akses. Uji pemulihan backup terenkripsi dan tinjau retensi serta kewajiban PDP. Jangan menyalin basis data demo ke produksi.

Untuk staging gunakan Nginx dengan root public, PHP-FPM, MySQL dan Redis privat, penyimpanan privat, supervisor worker, cron schedule:run setiap menit. Siapkan backup, rollback dan smoke test. Deployment produksi memerlukan persetujuan.
