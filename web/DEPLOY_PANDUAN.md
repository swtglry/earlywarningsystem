# Panduan Deploy EWS Kehadiran ke Hosting (cPanel)

Panduan ini ditulis agar bisa dijalankan **tanpa SSH**. Jika hosting Anda punya Terminal cPanel/SSH, langkah-langkah ditandai "(jika ada SSH)" bisa dipakai untuk mempermudah. Flask (prediksi) belum dibahas di sini; lihat bagian J.

## A. Persiapan di laptop

1. Pasang overlay terbaru ke folder `web`, lalu jalankan:
   `php artisan migrate`
   `php artisan test` (semua harus hijau)
2. Salin `.env.production.example` sebagai acuan; **jangan** unggah `.env` laptop.
3. Buat salinan folder `web` (misalnya `web_deploy`) agar paket dev di laptop tidak terganggu, lalu di salinan itu jalankan:
   `composer install --no-dev --optimize-autoloader`
   `npm ci` kemudian `npm run build` (menghasilkan `public/build`)
4. Siapkan database yang akan diunggah. Di laptop (database lokal):
   `php artisan migrate:fresh --seed`
   `php artisan ews:sandi-baru` → **catat tabel kata sandi baru** (hanya tampil sekali).
   Lalu ekspor database `ews_smk` dari phpMyAdmin (Export → Quick → SQL). Hasilnya berisi akun dengan sandi acak, bukan "password".
5. Di salinan `web_deploy`, **hapus**: folder `node_modules`, file `.env`, `.env.testing`, folder `tests`, dan isi `storage/logs`. Kompres menjadi `ews.zip`.

## B. Di cPanel

1. **MySQL Databases**: buat database, buat user, beri semua hak (All Privileges). Catat nama db, user, dan sandi (biasanya berawalan nama akun cPanel).
2. **phpMyAdmin**: pilih database baru → Import → unggah file `.sql` dari langkah A4.
3. **File Manager**: unggah `ews.zip` ke folder rumah (sejajar `public_html`, **bukan** di dalam `public_html`), ekstrak menjadi `ews/`.
4. **Domain**: arahkan subdomain (misalnya `ews.domainanda`) ke `ews/public`:
   cPanel → Domains → Create/Manage → Document Root = `ews/public`.
   Jika hosting tidak mengizinkan, alternatif: salin isi `ews/public` ke `public_html`, lalu di `public_html/index.php` ubah dua jalur `__DIR__.'/../...'` menjadi `__DIR__.'/../ews/...'`.
5. Salin `.env.production.example` menjadi `ews/.env` lalu isi semua nilai bertanda GANTI. `APP_KEY` bisa diambil dari `.env` laptop (`php artisan key:generate --show` untuk membuat baru). Karena database diimpor dengan data dari laptop, jangan ganti `APP_KEY` setelah ada sesi pengguna, tetapi mengganti `APP_KEY` aman di sini karena sandi memakai bcrypt, bukan enkripsi aplikasi.
6. **Izin tulis**: folder `ews/storage` dan `ews/bootstrap/cache` harus bisa ditulis (File Manager → Permissions 755; jika error "permission denied", 775).
7. Hapus berkas cache lama bila ada: `ews/bootstrap/cache/*.php` kecuali `.gitignore`, `packages.php`, dan `services.php` boleh dihapus juga (akan dibuat ulang).
8. Salin `feature_importance.csv` dari Colab ke `ews/storage/app/ews/feature_importance.csv` (agar halaman Analitik lengkap).
9. Pastikan **HTTPS** aktif (cPanel → SSL/TLS Status → Run AutoSSL). Tambahkan di `ews/public/.htaccess`, baris paling atas, bila belum ada pengalihan:
   `RewriteEngine On`
   `RewriteCond %{HTTPS} off`
   `RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]`
10. (jika ada SSH) di folder `ews`: `php artisan migrate --force` lalu `php artisan config:cache && php artisan route:cache`.

## C. Penjadwalan (cron)

cPanel → Cron Jobs → tambah, setiap menit:

`* * * * * /usr/local/bin/php /home/NAMA_CPANEL/ews/artisan schedule:run >> /dev/null 2>&1`

Jalur PHP bisa berbeda (`/usr/local/bin/ea-php82`). Cek di cPanel → MultiPHP Manager atau tanyakan penyedia. Penjadwal menjalankan prediksi tiap Jumat 15.00 WITA. **Selama Flask belum terpasang, prediksi otomatis akan berstatus gagal** (tidak merusak data).

## D. Email dengan Gmail

1. Akun Google → Keamanan → aktifkan **Verifikasi 2 langkah**.
2. Pencarian "Sandi aplikasi / App passwords" → buat sandi untuk "Mail" → salin 16 huruf (tanpa spasi) ke `MAIL_PASSWORD`.
3. `MAIL_USERNAME` dan `MAIL_FROM_ADDRESS` = alamat Gmail tersebut.
4. Jika email gagal dengan pesan koneksi: hosting kemungkinan memblokir port 587. Ganti `MAIL_PORT=465` dan tambah `MAIL_SCHEME=smtps`. Jika keduanya diblokir, tanyakan penyedia hosting atau pakai SMTP dari hosting (buat akun email di cPanel → Email Accounts, gunakan host `mail.domainanda`, port 465).
5. Batas Gmail sekitar 500 email per hari; sistem ini hanya mengirim satu ringkasan per penerima per prediksi.
6. Uji: login admin → **Status Pengiriman → Kirim email uji**.

## E. Telegram

1. Telegram → @BotFather → `/mybots` → pilih bot → **API Token → Revoke current token**. Salin token baru ke `TELEGRAM_BOT_TOKEN`. Jangan pernah mengirim token atau tangkapan layar yang memuatnya.
2. Setiap penerima membuka bot dan menekan **Start**.
3. Mengambil chat ID: setelah penerima menekan Start, buka di browser `https://api.telegram.org/bot<TOKEN>/getUpdates` (ganti `<TOKEN>`), cari `"chat":{"id":123456789`. Angka itu dimasukkan di menu **Pengguna → Ubah → Chat ID Telegram**. Jangan membagikan halaman tersebut ke siapa pun karena URL-nya memuat token.
4. Uji: menu **Pengguna → Kirim uji**, atau **Status Pengiriman → Kirim Telegram uji**.

## F. Setelah situs hidup (wajib)

1. Buka `https://ews.domainanda/login`, masuk sebagai admin dengan sandi dari langkah A4.
2. Menu **Pengguna**: pastikan tidak ada peringatan "kata sandi bawaan". Bila ada, jalankan `ews:sandi-baru` atau ubah satu per satu.
3. Menu **Pengguna**: buat akun asli wali kelas dan guru BK, nonaktifkan akun contoh yang tidak dipakai.
4. Menu **Status Pengiriman**: kartu **Kesiapan kanal** harus hijau untuk Email (SMTP aktif) dan Telegram (token terisi).
5. Tekan **Lupa kata sandi?** pada halaman login dengan email Anda sendiri untuk memastikan email reset sampai.
6. Menu **Master Data**: periksa Kelas, Siswa, dan Hari Libur sesuai kebutuhan.

## G. Keamanan

- `APP_DEBUG=false`, `APP_ENV=production`, HTTPS aktif.
- `.env` tidak boleh bisa diunduh lewat browser (document root harus `public`).
- Ganti semua kata sandi bawaan; gunakan kata sandi minimal 8 karakter, makin panjang makin baik.
- Batasi akun admin seperlunya. Akun yang tidak dipakai dinonaktifkan, bukan dibiarkan.
- Data siswa adalah data pribadi anak. Jika memakai data asli, dapatkan izin sekolah, batasi akses sesuai peran, dan jangan unggah data ke layanan pihak ketiga tanpa persetujuan.

## H. Cadangan dan pembaruan

- Cadangan: phpMyAdmin → Export database mingguan, simpan di luar hosting.
- Pembaruan kode: ulangi A3 dan A5, unggah ulang, ekstrak menimpa folder lama (jangan menimpa `.env` dan `storage/`), lalu bila ada migrasi baru jalankan impor SQL tambahan atau `php artisan migrate --force` (jika ada SSH).

## I. Jika ada masalah

- Halaman putih / error 500: buka `ews/storage/logs/laravel.log` di File Manager untuk melihat penyebabnya. Penyebab tersering: izin `storage`, `.env` salah, atau versi PHP kurang dari 8.2 (atur di MultiPHP Manager).
- "No application encryption key": `APP_KEY` kosong.
- Gaya tampilan tidak muncul: folder `public/build` tidak ikut terunggah.
- Email tidak masuk: lihat Status Pengiriman → Catatan, cek folder spam, ulangi bagian D.

## J. Flask (ditunda)

Fitur Risiko Siswa, Analitik, dan penjadwalan prediksi memerlukan layanan Flask. Sebelum Flask terpasang, halaman tersebut menampilkan data yang sudah ada (data demo) dan tombol "Jalankan Prediksi" akan menampilkan pesan gagal. Pilihan pemasangan (cPanel Python App) sudah dijelaskan terpisah; setelah terpasang isi `FLASK_URL` dan `FLASK_API_KEY` di `.env`.
