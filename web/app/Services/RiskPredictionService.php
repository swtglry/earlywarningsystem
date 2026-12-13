<?php

namespace App\Services;

use App\Models\Prediction;
use App\Models\PredictionRun;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Memanggil Flask API (/predict-batch), menyimpan hasil ke tabel predictions,
 * mencatat riwayat eksekusi (prediction_runs), lalu mengirim notifikasi siswa risiko Tinggi.
 */
class RiskPredictionService
{
    public function __construct(private AlertService $alerts)
    {
    }

    public function run(?string $tanggal = null, ?User $by = null, bool $notify = true, bool $force = false): PredictionRun
    {
        $run = PredictionRun::create([
            'tanggal_ref' => $tanggal,
            'status' => 'berjalan',
            'triggered_by' => $by?->id,
            'started_at' => now(),
        ]);

        try {
            $payload = array_filter(
                ['tanggal_ref' => $tanggal, 'include_features' => true],
                fn ($v) => $v !== null
            );

            $response = Http::withHeaders(['X-API-KEY' => config('ews.flask_key')])
                ->acceptJson()
                ->timeout(config('ews.flask_timeout'))
                ->post(config('ews.flask_url') . '/predict-batch', $payload)
                ->throw();

            $json = $response->json();
            if (! is_array($json) || empty($json['ok']) || ! isset($json['hasil']) || ! is_array($json['hasil'])) {
                throw new \RuntimeException('Respons Flask tidak valid.');
            }

            $tanggalRef = $json['tanggal_ref'];
            $known = Student::whereIn('id', array_column($json['hasil'], 'student_id'))->pluck('id')->flip();
            $now = now();
            $rows = [];
            $count = ['Rendah' => 0, 'Sedang' => 0, 'Tinggi' => 0];

            foreach ($json['hasil'] as $h) {
                if (! isset($known[$h['student_id']])) {
                    continue;
                }
                $rows[] = [
                    'student_id' => (int) $h['student_id'],
                    'tanggal_ref' => $tanggalRef,
                    'probabilitas' => round((float) $h['probabilitas'], 4),
                    'risiko' => $h['risiko'],
                    'fitur' => isset($h['fitur']) ? json_encode($h['fitur']) : null,
                    'model_version' => $json['model_version'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $count[$h['risiko']] = ($count[$h['risiko']] ?? 0) + 1;
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                Prediction::upsert(
                    $chunk,
                    ['student_id', 'tanggal_ref'],
                    ['probabilitas', 'risiko', 'fitur', 'model_version', 'updated_at']
                );
            }

            $run->update([
                'tanggal_ref' => $tanggalRef,
                'status' => 'selesai',
                'jumlah_siswa' => count($rows),
                'rendah' => $count['Rendah'],
                'sedang' => $count['Sedang'],
                'tinggi' => $count['Tinggi'],
                'pesan' => ! empty($json['peringatan']) ? implode(' | ', $json['peringatan']) : null,
                'finished_at' => now(),
            ]);

            if ($notify) {
                $s = $this->alerts->sendHighRiskDigest($run, $force);
                $run->update([
                    'notifikasi' => "terkirim {$s['terkirim']}, dilewati {$s['dilewati']}, gagal {$s['gagal']}",
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
            $run->update([
                'status' => 'gagal',
                'pesan' => Str::limit($e->getMessage(), 500),
                'finished_at' => now(),
            ]);

            // Operasional: beri tahu Admin bahwa proses gagal, terlepas dari flag $notify
            // (yang hanya mengatur pengiriman ringkasan risiko ke guru BK/wali kelas).
            try {
                $this->alerts->notifyAdminsRunFailed($run->refresh());
            } catch (\Throwable $inner) {
                report($inner);
            }
        }

        return $run->refresh();
    }
}
