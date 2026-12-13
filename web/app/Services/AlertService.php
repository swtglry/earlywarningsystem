<?php

namespace App\Services;

use App\Mail\HighRiskDigestMail;
use App\Models\AlertLog;
use App\Models\Prediction;
use App\Models\PredictionRun;
use App\Models\User;
use App\Notifications\HighRiskDigest;
use App\Notifications\RunFailedAlert;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Mengirim ringkasan siswa risiko TINGGI, dengan ISI PESAN DIBEDAKAN PER PERAN:
 *  - guru BK   : ringkasan koordinatif lintas kelas (semua siswa, sebaran per kelas, tren mingguan)
 *  - wali kelas: ringkasan personal untuk kelasnya saja, disertai alasan singkat per siswa (RiskExplainer)
 *  - admin     : TIDAK menerima data risiko siswa (pemisahan wewenang/privasi), hanya notifikasi
 *                operasional lewat notifyAdminsRunFailed() bila proses prediksi gagal dijalankan.
 * Lewat 3 kanal: in-app (database), email, Telegram. Setiap percobaan dicatat di alert_logs.
 * Akun yang dinonaktifkan tidak menerima pesan.
 */
class AlertService
{
    public const CHANNELS = ['database', 'email', 'telegram'];
    public const SUDAH_TERKIRIM = 'Sudah pernah terkirim untuk tanggal ini.';

    public function sendHighRiskDigest(PredictionRun $run, bool $force = false): array
    {
        return $this->dispatchDigest((string) $run->tanggal_ref, $force, false);
    }

    /**
     * Kirim ulang hanya kanal yang percobaan terakhirnya Gagal (atau Telegram yang tadinya
     * dilewati karena token/chat ID belum ada). Tidak pernah mengirim ganda untuk yang sudah terkirim.
     */
    public function retryFailed(string $tanggal): array
    {
        return $this->dispatchDigest($tanggal, false, true);
    }

    private function dispatchDigest(string $tanggal, bool $force, bool $onlyRetry): array
    {
        $summary = ['terkirim' => 0, 'dilewati' => 0, 'gagal' => 0];

        $high = Prediction::with('student.schoolClass')
            ->where('tanggal_ref', $tanggal)
            ->where('risiko', 'Tinggi')
            ->orderByDesc('probabilitas')
            ->get();

        if ($high->isEmpty()) {
            return $summary;
        }

        $users = User::whereIn('role', ['guru_bk', 'wali_kelas'])
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        // Dihitung sekali per tanggal (dipakai bersama oleh semua wali kelas), bukan per penerima.
        $populasi = $this->populasiFitur($tanggal);
        $bobot = $this->bobotFitur();

        foreach ($users as $user) {
            $items = $user->role === 'guru_bk'
                ? $high
                : $high->filter(fn ($p) => $user->class_id && (int) $p->student->class_id === (int) $user->class_id);

            if ($items->isEmpty()) {
                continue;
            }

            $data = $this->payload($tanggal, $items, $user->role, $populasi, $bobot);

            foreach (self::CHANNELS as $channel) {
                if ($onlyRetry && ! $this->needsRetry($user, $channel, $tanggal)) {
                    continue;
                }

                [$status, $note] = $this->sendOne($user, $channel, $data, $tanggal, $force);
                $summary[$status]++;

                AlertLog::create([
                    'user_id' => $user->id,
                    'tanggal_ref' => $tanggal,
                    'channel' => $channel,
                    'status' => $status,
                    'jumlah_siswa' => $data['jumlah'],
                    'pesan' => $note,
                ]);
            }
        }

        return $summary;
    }

    private function needsRetry(User $user, string $channel, string $tanggal): bool
    {
        $last = AlertLog::where(['user_id' => $user->id, 'channel' => $channel])
            ->whereDate('tanggal_ref', $tanggal)
            ->orderByDesc('id')
            ->first();

        if (! $last) {
            return false;
        }
        if ($last->status === 'gagal') {
            return true;
        }

        // Telegram yang dulu dilewati hanya layak diulang bila kini token dan chat ID sudah ada
        return $last->status === 'dilewati'
            && $channel === 'telegram'
            && $last->pesan !== self::SUDAH_TERKIRIM
            && filled(config('ews.telegram_token'))
            && filled($user->telegram_chat_id);
    }

    /** Jumlah pasangan (penerima, kanal) yang layak dikirim ulang pada tanggal itu. */
    public function countRetryable(string $tanggal): int
    {
        $pairs = AlertLog::whereDate('tanggal_ref', $tanggal)->select('user_id', 'channel')->distinct()->get();
        $users = User::whereIn('id', $pairs->pluck('user_id')->filter()->unique())->where('is_active', true)->get()->keyBy('id');

        return $pairs->filter(fn ($p) => $users->has($p->user_id) && $this->needsRetry($users[$p->user_id], $p->channel, $tanggal))->count();
    }

    /** Pesan uji untuk akun yang sedang login: memastikan kanal benar-benar bekerja. @return array{0:bool,1:string} */
    public function sendTest(User $user, string $channel): array
    {
        try {
            if ($channel === 'email') {
                Mail::raw(
                    "Halo {$user->name},\n\nIni email uji dari EWS Kehadiran SMK Negeri 6 Manado. Jika Anda membacanya, pengiriman email berfungsi.",
                    fn ($m) => $m->to($user->email)->subject('Tes email - EWS Kehadiran')
                );
                $mailer = (string) config('mail.default');

                return in_array($mailer, ['log', 'array'], true)
                    ? [false, 'Email hanya ditulis ke storage/logs/laravel.log karena MAIL_MAILER=' . $mailer . '. Atur SMTP di .env agar masuk ke kotak surat.']
                    : [true, "Email uji dikirim ke {$user->email}. Periksa kotak masuk (dan folder spam)."];
            }

            if ($channel === 'telegram') {
                $token = config('ews.telegram_token');
                if (! $token) {
                    return [false, 'TELEGRAM_BOT_TOKEN belum diisi di .env.'];
                }
                if (! $user->telegram_chat_id) {
                    return [false, 'Akun Anda belum punya chat ID Telegram. Isi di menu Pengguna.'];
                }
                Http::timeout(15)->asForm()
                    ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                        'chat_id' => $user->telegram_chat_id,
                        'text' => "Tes EWS Kehadiran: halo {$user->name}, Telegram Anda sudah terhubung.",
                    ])->throw();

                return [true, 'Pesan Telegram uji dikirim. Periksa aplikasi Telegram Anda.'];
            }
        } catch (\Throwable $e) {
            report($e);

            return [false, 'Gagal: ' . Str::limit($e->getMessage(), 200)];
        }

        return [false, 'Kanal tidak dikenal.'];
    }

    /** @return array{0:string,1:?string} [status, catatan] */
    private function sendOne(User $user, string $channel, array $data, string $tanggal, bool $force): array
    {
        if (! $force && AlertLog::where([
            'user_id' => $user->id,
            'channel' => $channel,
            'status' => 'terkirim',
        ])->whereDate('tanggal_ref', $tanggal)->exists()) {
            return ['dilewati', self::SUDAH_TERKIRIM];
        }

        try {
            switch ($channel) {
                case 'database':
                    $user->notify(new HighRiskDigest($data));
                    break;

                case 'email':
                    Mail::to($user->email)->send(new HighRiskDigestMail($data, $user->name));
                    break;

                case 'telegram':
                    $token = config('ews.telegram_token');
                    if (! $token) {
                        return ['dilewati', 'TELEGRAM_BOT_TOKEN belum diisi.'];
                    }
                    if (! $user->telegram_chat_id) {
                        return ['dilewati', 'Pengguna belum punya telegram_chat_id.'];
                    }
                    Http::timeout(15)->asForm()
                        ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                            'chat_id' => $user->telegram_chat_id,
                            'text' => $this->telegramText($data, $user->name),
                            'disable_web_page_preview' => true,
                        ])->throw();
                    break;
            }
        } catch (\Throwable $e) {
            report($e);
            return ['gagal', Str::limit($e->getMessage(), 300)];
        }

        return ['terkirim', null];
    }

    /**
     * Susun isi pesan. $role menentukan bentuknya:
     *  - wali_kelas: fokus kelasnya saja + alasan singkat per siswa (RiskExplainer)
     *  - guru_bk   : lintas kelas, sebaran per kelas, tren mingguan, tanpa rincian alasan per siswa
     */
    private function payload(string $tanggal, Collection $items, string $role, array $populasi, array $bobot): array
    {
        $max = (int) config('ews.max_list', 15);

        $data = [
            'tanggal_ref' => $tanggal,
            'peran' => $role,
            'jumlah' => $items->count(),
            'lainnya' => max(0, $items->count() - $max),
        ];

        if ($role === 'wali_kelas') {
            $data['siswa'] = $items->take($max)->map(function ($p) use ($populasi, $bobot) {
                $alasan = is_array($p->fitur)
                    ? array_map(fn ($a) => $a['teks'], RiskExplainer::explain($p->fitur, $populasi, $bobot, 0.75, 2))
                    : [];

                return [
                    'id' => $p->student_id,
                    'nama' => $p->student->nama,
                    'kelas' => $p->student->schoolClass->nama_kelas ?? '-',
                    'probabilitas' => (int) round($p->probabilitas * 100),
                    'alasan' => $alasan,
                ];
            })->values()->all();

            return $data;
        }

        // guru_bk
        $data['per_kelas'] = $items->groupBy(fn ($p) => $p->student->schoolClass->nama_kelas ?? '-')
            ->map(fn ($grp, $nama) => ['kelas' => $nama, 'jumlah' => $grp->count()])
            ->sortByDesc('jumlah')
            ->values()->all();

        $data['tren'] = $this->trenMingguan($tanggal, $items->count());

        $data['siswa'] = $items->take($max)->map(fn ($p) => [
            'id' => $p->student_id,
            'nama' => $p->student->nama,
            'kelas' => $p->student->schoolClass->nama_kelas ?? '-',
            'probabilitas' => (int) round($p->probabilitas * 100),
        ])->values()->all();

        return $data;
    }

    /** Fitur semua siswa pada tanggal acuan yang sama, untuk perbandingan persentil RiskExplainer. */
    private function populasiFitur(string $tanggal): array
    {
        return Prediction::where('tanggal_ref', $tanggal)
            ->whereNotNull('fitur')
            ->pluck('fitur')
            ->filter(fn ($f) => is_array($f))
            ->values()->all();
    }

    /** Bobot Gini importance (hasil training) untuk mengurutkan alasan yang paling relevan dulu. */
    private function bobotFitur(): array
    {
        return FeatureImportance::weights(FeatureImportance::read());
    }

    /** Bandingkan jumlah siswa Tinggi dengan 7 hari sebelumnya. Null bila tidak ada data pembanding. */
    private function trenMingguan(string $tanggal, int $tinggiSekarang): ?array
    {
        $sebelumnya = Carbon::parse($tanggal)->subDays(7)->toDateString();
        if (! Prediction::where('tanggal_ref', $sebelumnya)->exists()) {
            return null;
        }
        $tinggiLalu = Prediction::where('tanggal_ref', $sebelumnya)->where('risiko', 'Tinggi')->count();
        $selisih = $tinggiSekarang - $tinggiLalu;

        return [
            'sebelumnya' => $tinggiLalu,
            'selisih' => $selisih,
            'arah' => $selisih > 0 ? 'naik' : ($selisih < 0 ? 'turun' : 'tetap'),
        ];
    }

    private function telegramText(array $data, string $penerima): string
    {
        return ($data['peran'] ?? 'guru_bk') === 'wali_kelas'
            ? $this->telegramTextWali($data, $penerima)
            : $this->telegramTextBk($data, $penerima);
    }

    private function telegramTextWali(array $data, string $penerima): string
    {
        $lines = [
            'EWS Kehadiran - Peringatan Dini (Kelas Anda)',
            "Yth. {$penerima},",
            "Tanggal acuan: {$data['tanggal_ref']}",
            '',
            "{$data['jumlah']} siswa di kelas Anda berisiko TINGGI tidak hadir 5 hari sekolah ke depan:",
            '',
        ];
        foreach ($data['siswa'] as $i => $s) {
            $lines[] = ($i + 1) . ". {$s['nama']} - {$s['probabilitas']}%";
            foreach (($s['alasan'] ?? []) as $a) {
                $lines[] = "   - {$a}";
            }
        }
        if ($data['lainnya'] > 0) {
            $lines[] = "... dan {$data['lainnya']} siswa lainnya.";
        }
        $lines[] = '';
        $lines[] = 'Mohon segera hubungi orang tua/wali siswa yang bersangkutan.';

        return implode("\n", $lines);
    }

    private function telegramTextBk(array $data, string $penerima): string
    {
        $lines = [
            'EWS Kehadiran - Ringkasan Mingguan',
            "Yth. {$penerima},",
            "Tanggal acuan: {$data['tanggal_ref']}",
            '',
            "Siswa berisiko TINGGI: {$data['jumlah']}" . $this->trenText($data['tren'] ?? null),
        ];
        if (! empty($data['per_kelas'])) {
            $lines[] = '';
            $lines[] = 'Sebaran per kelas:';
            foreach ($data['per_kelas'] as $k) {
                $lines[] = "- {$k['kelas']}: {$k['jumlah']}";
            }
        }
        $lines[] = '';
        $lines[] = 'Prioritas tertinggi:';
        foreach ($data['siswa'] as $i => $s) {
            $lines[] = ($i + 1) . ". {$s['nama']} ({$s['kelas']}) - {$s['probabilitas']}%";
        }
        if ($data['lainnya'] > 0) {
            $lines[] = "... dan {$data['lainnya']} siswa lainnya.";
        }
        $lines[] = '';
        $lines[] = 'Mohon dikoordinasikan dengan wali kelas terkait untuk tindak lanjut konseling.';

        return implode("\n", $lines);
    }

    private function trenText(?array $tren): string
    {
        if (! $tren) {
            return '';
        }

        return match ($tren['arah']) {
            'naik' => " (naik {$tren['selisih']} dari minggu lalu)",
            'turun' => ' (turun ' . abs($tren['selisih']) . ' dari minggu lalu)',
            default => ' (sama dengan minggu lalu)',
        };
    }

    /**
     * Notifikasi OPERASIONAL ke Admin ketika proses prediksi GAGAL dijalankan (mis. Flask tidak
     * merespons). Sengaja terpisah dari sendHighRiskDigest(): TIDAK memuat data siswa sama sekali
     * (admin tidak berwenang atas data risiko individual) dan TIDAK dicatat di alert_logs (log itu
     * khusus untuk pengiriman ringkasan risiko per tanggal_ref, bukan status infrastruktur).
     */
    public function notifyAdminsRunFailed(PredictionRun $run): void
    {
        $admins = User::where('role', 'admin')->where('is_active', true)->get();

        foreach ($admins as $admin) {
            $admin->notify(new RunFailedAlert($run));

            try {
                Mail::raw(
                    "Proses prediksi risiko ketidakhadiran EWS GAGAL dijalankan.\n\n"
                    ."Tanggal acuan: {$run->tanggal_ref}\n"
                    ."Penyebab: {$run->pesan}\n\n"
                    .'Tindakan: periksa status layanan Flask, lalu jalankan ulang prediksi dari menu Risiko.',
                    fn ($m) => $m->to($admin->email)->subject('[EWS] Prediksi mingguan GAGAL - ' . $run->tanggal_ref)
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
