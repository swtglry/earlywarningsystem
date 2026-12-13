<?php

namespace App\Notifications;

use App\Models\PredictionRun;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi OPERASIONAL untuk Admin: proses prediksi mingguan gagal dijalankan
 * (mis. layanan Flask tidak merespons). Tidak pernah memuat data siswa.
 */
class RunFailedAlert extends Notification
{
    public function __construct(public PredictionRun $run) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'tipe' => 'operasional',
            'tanggal_ref' => $this->run->tanggal_ref,
            'pesan' => $this->run->pesan,
            'waktu' => optional($this->run->finished_at)->toDateTimeString(),
        ];
    }
}
