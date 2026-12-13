<?php

namespace App\Console\Commands;

use App\Services\RiskPredictionService;
use Illuminate\Console\Command;

class RunPredictions extends Command
{
    protected $signature = 'ews:predict
        {--tanggal= : Tanggal acuan YYYY-MM-DD (default: tanggal absensi terakhir)}
        {--no-notify : Simpan prediksi saja, jangan kirim notifikasi}
        {--force : Kirim ulang notifikasi walau sudah pernah terkirim untuk tanggal ini}';

    protected $description = 'Panggil Flask API, simpan prediksi risiko ketidakhadiran, dan kirim notifikasi risiko tinggi';

    public function handle(RiskPredictionService $service): int
    {
        $this->info('Memanggil Flask API ' . config('ews.flask_url') . ' ...');

        $run = $service->run(
            $this->option('tanggal') ?: null,
            null,
            ! $this->option('no-notify'),
            (bool) $this->option('force')
        );

        if ($run->status !== 'selesai') {
            $this->error('Prediksi GAGAL: ' . $run->pesan);
            return self::FAILURE;
        }

        $this->table(['Tanggal acuan', 'Siswa', 'Rendah', 'Sedang', 'Tinggi'], [[
            $run->tanggal_ref,
            $run->jumlah_siswa,
            $run->rendah,
            $run->sedang,
            $run->tinggi,
        ]]);
        if ($run->pesan) {
            $this->warn('Peringatan: ' . $run->pesan);
        }
        if ($run->notifikasi) {
            $this->line('Notifikasi: ' . $run->notifikasi);
        }

        return self::SUCCESS;
    }
}
