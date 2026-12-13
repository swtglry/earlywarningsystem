# memory.md — Proyek Skripsi EWS Kehadiran (Random Forest)

> Dokumen ini adalah "ingatan" proyek. Tempelkan/unggah ke sesi baru agar pekerjaan bisa dilanjutkan tanpa mengulang.
> Terakhir diperbarui: 2026-10-24 (Langkah 3 dikonfirmasi pengguna; Langkah 4 kode dibuat & diuji).

## 1. Identitas
- Judul: Implementasi Algoritma Random Forest untuk Prediksi Risiko Ketidakhadiran pada Sistem Peringatan Dini di SMK Negeri 6 Manado
- Penulis: Sweet Glory Kumontoy (22210171), Teknik Informatika, Universitas Negeri Manado
- Metode pengembangan: Prototype (komunikasi, perencanaan cepat, pemodelan desain, konstruksi prototype, penyebaran & umpan balik)
- Pengguna sistem: Admin, Wali Kelas, Guru BK/Kesiswaan

## 2. Lingkungan kerja
- Laptop Asus Expertbook i7 gen 13, RAM 16 GB, SSD 1 TB, Windows 11
- Machine learning: Google Colab (Python, scikit-learn, pandas, numpy, imbalanced-learn, joblib)
- Web: Laragon (PHP, MySQL, phpMyAdmin), Laravel, Vue.js, VS Code, Postman, Git/GitHub
- ML API: Flask (lokal, venv)

## 3. Keputusan desain (hasil revisi sesi 1)
| Topik | Keputusan |
|---|---|
| Data | **Sintetis** (SMK fiktif mengikuti pola SMKN 6 Manado). Wajib ditulis di Bab III/batasan sebagai data simulasi; validasi data riil = penelitian lanjutan. Konfirmasi ke dosen pembimbing. |
| Titik observasi | Hari sekolah terakhir tiap minggu (Jumat) |
| Label (target) | 1 jika siswa tidak hadir (Sakit/Izin/Alpa) **>=2 hari dari 5 hari sekolah berikutnya**; target rasio positif ±15% (85:15) |
| Split data | **Berbasis waktu** (minggu awal = train, minggu akhir = test; validasi diambil dari ujung train). Bukan acak. |
| Imbalance | Bandingkan 3 skenario: tanpa penanganan, class_weight='balanced', SMOTE (hanya data train, pakai imblearn Pipeline) |
| Baseline | Rule-based: >=3 hari absen dalam 30 hari terakhir = risiko tinggi |
| Kategori risiko | Awal: Rendah <30%, Sedang 30-70%, Tinggi >70%. Batas final **dikalibrasi dari kurva precision-recall pada data validasi** (karena 30/70 hampir tidak memicu "Tinggi" pada data 15% positif). Pertimbangkan CalibratedClassifierCV. |
| Target performa | Accuracy >=80%, Recall >=75%, AUC-ROC >=0,80 |
| Frontend | **Laravel Breeze + Vue + Inertia** (satu project; tanpa SPA terpisah/Sanctum) |
| Notifikasi | **Telegram Bot + in-app + email via Mailtrap**. WhatsApp Cloud API dikeluarkan dari MVP (disebut sbg pengembangan lanjutan). |
| ML serving | Flask API lokal, endpoint `/predict-batch`, membaca MySQL langsung |
| Konsistensi fitur | **Satu file `features.py`** dipakai di Colab dan Flask (hindari training-serving skew) |
| Penjadwalan | Laravel Scheduler tiap Jumat sore memanggil Flask lalu menyimpan hasil & mengirim notifikasi |

## 4. Arsitektur
```
[Colab] generate data -> EDA -> features.py -> latih RF -> model.joblib + metrik
        | (CSV sama)                                  |
        v                                             v
[Laragon MySQL] <-- Laravel (Breeze+Vue+Inertia) --> [Flask /predict-batch]
tabel: users, classes, students, attendances, holidays, predictions, notifications
Scheduler (Jumat) -> Flask -> simpan predictions -> Telegram / email / in-app
```

## 5. 15 fitur (semua hanya memakai data <= hari observasi)
- Temporal (3): `bulan`, `minggu_ke_semester`, `minggu_ke_bulan`
- Frekuensi (6): `absen_7h`, `absen_14h`, `absen_30h`, `terlambat_30h`, `alpa_30h`, `persen_hadir_semester`
- Pola perilaku (6): `streak_absen_kini`, `streak_terpanjang_30h`, `rasio_absen_senin_jumat`, `hari_sejak_absen_terakhir`, `tren_absen` (14h terakhir dikurangi 14h sebelumnya), `skor_konsistensi_mingguan`

## 6. Data sintetis (Langkah 1) — HASIL
- Script: `01_generate_data.py` (seed 42). Output di folder `data/`:
  `students.csv` (360), `classes.csv` (12: X/XI/XII x TKJ/RPL/AKL/OTKP), `holidays.csv`, `attendances.csv` (75.600 baris, 210 hari sekolah, 2025-07-14 s/d 2026-06-12), `_ground_truth_laten.csv` (kunci jawaban, JANGAN dipakai sebagai fitur).
- Status: tanggal, status (Hadir/Terlambat/Sakit/Izin/Alpa), jam_masuk.
- Hasil kalibrasi: label minggu-depan positif = 15,0%; rata-rata absen harian ±11%; hari Senin tertinggi (±13%), Jumat kedua; ±30% siswa absen >10%.
- Catatan: angka absen harian ±11% adalah konsekuensi dari target label 15% (>=2 dari 5 hari). Bila ingin lebih rendah, turunkan `TARGET_POS_RATE` (mis. 0,12) atau ubah label.
- Pola yang ditanam: heterogenitas siswa, 10% siswa berisiko, 8% siswa memburuk, Monday/Friday effect, episode absen beberapa hari, musiman ringan, noise.
- Perkiraan baris dataset model: ±(360 siswa x ±41 minggu) = ±14.700 baris siswa-minggu.

## 7. Struktur folder yang disarankan
```
skripsi_ews/
  data/                 <- CSV dari Langkah 1
  ml/                   <- notebook Colab, features.py, model.joblib, metrics.json
  flask_api/            <- app.py, features.py (salinan), model.joblib, requirements.txt
  web/                  <- project Laravel (C:\laragon\www\ews-smk)
  memory.md
```

## 8. Rencana tahapan & status
- [x] Revisi desain & keputusan (sesi 1)
- [x] Langkah 1a: script generator data sintetis dibuat dan diuji
- [x] Langkah 0: setup Laragon/Laravel/Python venv/Git (dikonfirmasi pengguna)
- [x] Langkah 1b: generator dijalankan di Colab, CSV di Drive `skripsi_ews/data` & lokal
- [x] Langkah 2: `ml/features.py`, `ml/02_features_eda.ipynb` dibuat & diuji (lihat bagian 11)
- [x] Langkah 3: `ml/03_train_rf.ipynb` dijalankan pengguna di Colab (sklearn 1.6.1); hasil sama dgn sandbox
- [x] Langkah 4: Flask API dijalankan pengguna: test_api.py 12/12 lulus (uji fidelitas dilewati karena dataset tidak ada di laptop), /health & /predict OK di Postman (Local mode: request dibuat manual, API_KEY di .env = `ganti`)
- [x] Langkah 5: overlay diterapkan pengguna. `migrate:fresh --seed` sukses (12 kelas, 360 siswa, 30 libur, 75600 absensi, 14 akun) dan `php artisan test` 13/13 lulus. (5C login/5D input absensi/5E Flask-MySQL belum dilaporkan pengguna; phpMyAdmin menampilkan ~75.582 = estimasi InnoDB, bukan jumlah sebenarnya; gunakan SELECT COUNT(*).) Catatan: sempat salah edit .env Flask alih-alih web\.env -> database masuk SQLite; sudah diperbaiki.
- [x] Langkah 6: overlay diterapkan pengguna. `php artisan test` 52 lulus + 1 gagal (ExampleTest bawaan: `/` kini redirect 302; diperbaiki dengan assertStatus(302) -> 53 lulus). Telegram: chat id sudah ditemukan & berfungsi (token sempat terekspos di screenshot -> disarankan /revoke; jangan tempel token di chat). 6C (demo-attendance --force + ews:predict --no-notify) dilaporkan beres secara umum.
- [~] Langkah 7: overlay `ews_overlay_langkah7.zip` dibuat (halaman /analitik, detail siswa /siswa/{id}, layout menu, registrasi publik dimatikan); menunggu pengguna menerapkan. Hosting: Python 3.10, PHP 8.2, Node/MySQL menyesuaikan.
- [ ] Langkah 8: black box testing, rekap hasil untuk Bab IV-V

## 9. Catatan perbaikan proposal (untuk saat menulis)
- Bab III bagian "C. Alat dan Bahan" kedua seharusnya "Lokasi dan Waktu Penelitian".
- Rujukan "Tabel 2.1" di Bab II.A.4 seharusnya "Tabel 1".
- Sisa teks salah di Bab II.A.2: "periode download style berikutnya" (ganti "periode berikutnya").
- Ganti "d'co" dengan "dkk." di Bab II.C (Alkan, Sohail, Nalatissifa).
- Entri pustaka Rojas (2022): judul jurnal "Un Journal de Asfae Chile" perlu dicek; sitasi Smith & Gutiérrez vs Rojas tidak konsisten.
- Tambahkan di batasan masalah: data sintetis, definisi label 5 hari sekolah, WhatsApp tidak diimplementasikan.
- Rasio 85:15 harus sesuai dengan definisi label (lihat bagian 3).
- Sebutkan rincian 15 fitur (bagian 5) pada tahap Pemodelan Desain.

## 10. Prinsip kerja yang disepakati
- Jawaban dan panduan berbahasa Indonesia, langkah demi langkah dari yang paling awal.
- Fitur dihitung hanya dari data sebelum/sama dengan hari observasi (tanpa kebocoran).
- SMOTE hanya di data train. Evaluasi di data test berbasis waktu.
- Update file ini setiap akhir tahap.

## 11. Langkah 2 — HASIL (features.py & dataset)
- File: `ml/features.py` (fungsi `compute_features`, `time_split`, konstanta `FEATURES`), `ml/02_features_eda.ipynb`.
- Output notebook (ke `ml/` di Drive): `dataset_siswa_minggu.csv` (13.680 baris), `baseline_dan_fitur.json`, 3 gambar EDA.
- Titik observasi: hari sekolah terakhir tiap minggu ISO; riwayat minimal 20 hari sekolah; label pakai 5 hari sekolah berikutnya.
- Split waktu (jeda 1 minggu antar set): train 8.280 baris (15,4% positif), val 2.160 (15,3%), test 2.520 (13,7%); 720 baris dibuang (jeda).
- Uji anti-kebocoran lulus (fitur identik bila data setelah tanggal ref dihapus).
- Definisi: `rasio_absen_senin_jumat` memakai jendela 60 hari; `hari_sejak_absen_terakhir` dibatasi 60; `skor_konsistensi_mingguan` = 1/(1+std absen mingguan 8 minggu); `persen_hadir_semester` menganggap Terlambat = hadir.
- Baseline rule (absen_30h>=3) pada data uji: Accuracy 0,790, Precision 0,357, Recall 0,674, F1 0,467.
- Cek awal (bukan hasil final): RF class_weight=balanced, AUC test ±0,82; recall naik jika threshold diturunkan tetapi accuracy turun. Target Accuracy>=80% DAN Recall>=75% sekaligus mungkin sulit; bahas trade-off di Langkah 3 (tuning threshold, bandingkan skenario).
- Fitur teratas awal: hari_sejak_absen_terakhir, persen_hadir_semester, absen_7h, streak_absen_kini.

## 12. Langkah 3 — HASIL (uji di sandbox; angka di Colab pengguna harus sama/hampir sama, seed 42)
- Notebook: `ml/03_train_rf.ipynb`. Output ke `ml/`: `model.joblib` (bundle: model, features, thresholds, versi sklearn), `hasil_model.json`, `feature_importance.csv`, `hasil_roc_pr.png`, `hasil_confusion_level.png`, `hasil_feature_importance.png`.
- Tuning grid kecil (24 kombinasi/skenario) dipilih dengan PR-AUC data VALIDASI.
- Skenario (TEST, threshold 0.5): A tanpa penanganan AUC 0,820 (Acc 0,897; Rec 0,439); B class_weight AUC 0,820 (Acc 0,874; Rec 0,608); C SMOTE AUC 0,818 (Acc 0,870; Rec 0,602). Ketiganya setara; model akhir terpilih = A (PR-AUC validasi tertinggi). Temuan: SMOTE tidak memberi keuntungan berarti pada RF; tulis jujur sebagai hasil perbandingan.
- Threshold dari validasi: t_sedang=0,11 (Recall>=75%), t_tinggi=0,28 (F1 maks). Batas proposal 30/70 hanya menghasilkan 107 siswa "Tinggi" dari 2.520 dan recall tinggi rendah (0,70: Recall 0,265).
- Titik operasi TEST: t=0,11 -> Acc 0,761, Prec 0,335, Rec 0,762; t=0,28 -> Acc 0,879, Prec 0,554, Rec 0,578, F1 0,566; t=0,50 -> Acc 0,897, Rec 0,439.
- Target proposal: AUC>=0,80 terpenuhi (0,820). Accuracy>=80% dan Recall>=75% TIDAK tercapai di titik operasi yang sama (trade-off). Usulan perumusan: Accuracy>=80% pada threshold Tinggi, Recall>=75% pada gabungan Sedang+Tinggi. Konfirmasi ke dosen pembimbing.
- Level risiko di TEST: Rendah 69% siswa-minggu (absen nyata 4,7%), Sedang 16,8% (14,9%), Tinggi 14,2% (55,4%) -> gradasi jelas.
- Perbandingan baseline: recall setara 0,674 -> precision RF 0,497 vs baseline 0,357; F1 0,572 vs 0,467; AUC RF 0,820 vs baseline (skor absen_30h) 0,799. Keunggulan RF nyata tapi moderat (data sintetis didominasi jumlah absen).
- Feature importance teratas: hari_sejak_absen_terakhir, persen_hadir_semester, streak_absen_kini, alpa_30h (Gini); permutation: persen_hadir_semester, hari_sejak_absen_terakhir, streak_absen_kini.
- PENTING: `scikit-learn` di venv Flask harus SAMA dengan versi yang dicetak notebook (sandbox: 1.9.1; cek versi Colab pengguna di output sel terakhir).
- Keterbatasan untuk ditulis: probabilitas model tidak dikalibrasi (threshold ditentukan empiris, bukan makna probabilitas harfiah); data sintetis.

## 13. Konfirmasi hasil Colab pengguna (Langkah 3)
- Colab pengguna: scikit-learn **1.6.1** -> venv Flask harus `scikit-learn==1.6.1`. Python lokal/hosting: **maksimal 3.10** (ketentuan pengguna untuk hosting).
- Angka Colab = sandbox untuk A (AUC 0,820; Acc 0,897; Rec 0,439) dan titik operasi (t=0,11: Acc 0,761/Rec 0,762; t=0,28: Acc 0,879/Rec 0,578). B: AUC 0,821, Rec 0,602; C SMOTE: AUC 0,819, Rec 0,593 (beda tipis karena versi sklearn). Level risiko test: Rendah 1738 (4,7%), Sedang 423 (14,9%), Tinggi 359 (55,4%).
- Perumusan ulang target (usulan, belum dikonfirmasi dosen): Accuracy>=80% pada threshold Tinggi; Recall>=75% pada Sedang+Tinggi; AUC>=0,80.

## 14. Langkah 4 — Flask API
- Folder `flask_api/`: `app.py`, `features.py` (SALINAN dari ml/, harus identik), `model.joblib` (dari Colab, disalin pengguna), `requirements.txt`, `.env.example`, `test_api.py`, `postman_collection.json`.
- Endpoint: `GET /health` (tanpa key), `POST /predict-batch` {tanggal_ref?, student_ids?, include_features?}, `POST /predict` {student_id, tanggal_ref?}. Header `X-API-KEY` (dari .env `API_KEY`).
- Respons batch: tanggal_ref (dipetakan ke hari sekolah terakhir <= tanggal diminta), threshold, ringkasan per level, peringatan, hasil[] terurut probabilitas menurun (student_id, probabilitas, risiko, fitur{15}).
- Sumber data: `DATA_SOURCE=csv` (Langkah 4) atau `mysql` (Langkah 5-6). **Kontrak tabel MySQL** `attendances`: kolom `student_id` (int), `tanggal` (date), `status` (string persis: Hadir/Terlambat/Sakit/Izin/Alpa). Migrasi Laravel HARUS memakai nama ini (kolom lain boleh ada).
- Uji sandbox: 13/13 lulus (401, 400, 404, konsistensi batch-single, probabilitas API = notebook selisih <1e-3, Sabtu dipetakan ke Jumat). Jalur DB teruji dengan SQLite.
- Ketentuan hosting: **Python maks 3.10**. requirements.txt diperbarui (numpy>=2.0,<2.3; pandas>=2.2,<2.4; scikit-learn==1.6.1) dan DIUJI di Python 3.10.20: model dilatih di Python 3.12 (meniru Colab, sklearn 1.6.1/numpy 2.0.2) lalu dimuat di Python 3.10 -> 13/13 uji lulus.
- Jalankan: `cd flask_api; python -m venv venv; venv\Scripts\activate; pip install -r requirements.txt; copy .env.example .env; python app.py` (port 5000).
- Catatan produksi: dev server Flask cukup untuk prototype; siswa yang belum tercatat pada tanggal_ref dianggap hadir (ada peringatan di respons).

## 15. Ketentuan lingkungan (ditambahkan pengguna 2026-10-25)
- Python maksimal 3.10 (hosting). Colab boleh memakai Python bawaan (3.11/3.12); pickle model lintas versi sudah diuji aman.
- Belum ditanyakan: batas versi PHP/Node/MySQL di hosting -> tanyakan sebelum Langkah 5 (Laravel versi mengikuti PHP hosting).

## 16. Langkah 5 — Laravel (overlay, belum dijalankan di Laravel asli)
- Catatan: packagist diblokir di sandbox, jadi kode Laravel hanya dicek `php -l`, parsing CSV (PHP murni), dan render Vue via SSR smoke test (3 halaman OK). Belum pernah `migrate`/`php artisan test` sungguhan -> kemungkinan error pertama; minta pengguna menempelkan error.
- Target: Laravel `^12.0` + Breeze (Vue + Inertia, tanpa SSR/TypeScript/dark mode, PHPUnit). Lokasi project: `D:\Sweet\skripsi\skripsi_ews\web` (folder Laravel = `web`). Server dev: `php artisan serve` (8000) + `npm run dev`. Perlu PHP >= 8.2 (pengguna belum menyebut batas PHP hosting).
- Overlay berisi: 5 migrasi (classes, users+role/class_id/telegram_chat_id, students, attendances, holidays), model (SchoolClass tabel `classes`, Student, Attendance, Holiday), seeder dari CSV (`database/seeders/data/`), UserSeeder (admin@ews.test, bk@ews.test, wali01..12@ews.test, password `password`), controller (Dashboard, Attendance, Student), `routes/ews.php`, `routes/web.php` (ganti), halaman Vue (Dashboard, Absensi/Index, Siswa/Index), `tests/Feature/Ews/AttendanceAccessTest.php`, `.env.testing` (sqlite memory; mencegah test menghapus MySQL asli).
- Aturan akses: wali_kelas hanya kelas sendiri (403 bila lain); admin & guru_bk semua kelas. Absensi menolak Sabtu/Minggu, hari libur (tabel holidays), tanggal masa depan, siswa bukan anggota kelas. Simpan memakai upsert (unik student_id+tanggal).
- Tanggal default input absensi = hari sekolah setelah catatan terakhir (untuk data sintetis = 2026-06-15).
- Batasan: data sintetis berakhir 2026-06-12; mengisi tanggal jauh setelahnya (mis. Okt 2026) akan membuat `minggu_ke_semester` di features.py tidak akurat karena awal semester dideteksi dari data. Untuk demo isi minggu 15-19 Juni 2026.
- Titik cek 5B: phpMyAdmin `classes`=12, `students`=360, `attendances`=75600, `holidays`=30, `users`=14.
- Titik cek 5E: Flask DATA_SOURCE=mysql, DATABASE_URL=mysql+pymysql://root:@127.0.0.1:3306/ews_smk -> test_api.py harus tetap 12/12 dan ringkasan 2026-06-05 = Rendah 253 / Sedang 53 / Tinggi 54 (model pengguna bisa sedikit berbeda dari sandbox).

## 17. Langkah 6 — Integrasi Laravel-Flask & Peringatan Dini (overlay, belum dijalankan di Laravel asli)
- Overlay: config/ews.php; migrasi predictions, prediction_runs, alert_logs, notifications; model Prediction/PredictionRun/AlertLog; service RiskPredictionService (panggil Flask `/predict-batch`, upsert predictions, catat run, kirim alert) & AlertService; Notification HighRiskDigest (kanal database); Mailable HighRiskDigestMail + view blade; command `ews:predict {--tanggal} {--no-notify} {--force}`, `ews:demo-attendance {dari} {sampai} {--seed} {--force}` (data DEMO, jangan untuk evaluasi), `ews:telegram {email} {chat_id?}`; controller Risk/Notification/Dashboard(update); routes/ews.php & routes/console.php (diganti); Vue Risiko/Index, Notifikasi/Index, Dashboard (diganti); tests/Feature/Ews/PredictionFlowTest.php (15 uji).
- Aturan notifikasi: hanya risiko **Tinggi**. Ringkasan (digest) per penerima: guru_bk = semua siswa Tinggi; wali_kelas = siswa Tinggi di kelasnya; admin tidak menerima. Kanal: in-app (tabel notifications), email (Mailable; default MAIL_MAILER=log, opsional Mailtrap SMTP), Telegram (butuh TELEGRAM_BOT_TOKEN + users.telegram_chat_id). Idempoten: tidak kirim ulang untuk (user, tanggal_ref, kanal) yang sudah 'terkirim' kecuali --force. Setiap percobaan dicatat di alert_logs (terkirim/gagal/dilewati).
- Hanya admin & guru_bk boleh menjalankan prediksi dari web (/risiko/jalankan); wali kelas hanya melihat kelasnya.
- Scheduler: `Schedule::command('ews:predict')->weeklyOn(5,'15:00')->timezone('Asia/Makassar')`; dev: `php artisan schedule:work`; produksi/hosting: cron `* * * * * php artisan schedule:run`.
- .env Laravel tambahan: FLASK_URL=http://127.0.0.1:5000, FLASK_API_KEY=ganti (sama dengan API_KEY Flask), TELEGRAM_BOT_TOKEN= (rahasia, jangan dibagikan).
- Prasyarat Flask: `flask_api\.env` DATA_SOURCE=mysql + DATABASE_URL=mysql+pymysql://root:@127.0.0.1:3306/ews_smk; Flask harus berjalan saat prediksi.
- Alur demo: `php artisan ews:demo-attendance 2026-06-15 2026-06-19 --seed=7` -> `php artisan ews:predict` -> halaman /risiko, /notifikasi.


## 18. Langkah 7 - Analitik, detail siswa, perapian (overlay, belum dijalankan di Laravel asli)
- Overlay: AnalyticsController (/analitik: tren absen mingguan maks 26 minggu + filter kelas, distribusi risiko per kelas, 10 siswa teratas, riwayat jumlah Tinggi per tanggal acuan, feature importance), StudentController::show (/siswa/{id}, whereNumber; wali kelas hanya kelas sendiri -> 403; hanya field nis/nama/jk/kelas dikirim, tanpa email/telegram), services RiskExplainer (penjelasan deskriptif berbasis persentil vs seluruh siswa pada tanggal acuan yang sama, searah risiko, dibobot Gini; BUKAN SHAP, bukan sebab-akibat) dan FeatureImportance (baca CSV), komponen LineChart.vue (SVG murni, tanpa library), halaman Analitik/Index, Siswa/Show, Siswa/Index (nama jadi tautan), Dashboard (kartu Analitik), Layouts/AuthenticatedLayout.vue (menu 6 item, breakpoint md).
- feature_importance.csv harus disalin dari Colab ke `web/storage/app/ews/feature_importance.csv` (header `,gini,permutation_PR_AUC`); path bisa diubah lewat config('ews.importance_path').
- Registrasi publik dimatikan: komentari 2 route `register` di routes/auth.php; tests/Feature/Auth/RegistrationTest.php diganti (mengharapkan 404).
- Tes baru: tests/Unit/RiskExplainerTest.php (6 uji, lulus di sandbox dengan shim) + tests/Feature/Ews/AnalyticsTest.php (10 uji; belum dijalankan di Laravel asli). Smoke SSR Vue 7 halaman OK. Target total: 53 - 2 (RegistrationTest lama) + 2 (baru) + 6 + 10 = 69 uji.