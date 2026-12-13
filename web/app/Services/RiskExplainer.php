<?php

namespace App\Services;

/**
 * Penjelasan sederhana "mengapa siswa ini berisiko".
 *
 * BUKAN SHAP/LIME. Metode: untuk tiap fitur perilaku, hitung posisi (persentil) nilai siswa
 * dibanding SEMUA siswa pada tanggal acuan yang sama, searah dengan risiko (nilai lebih tinggi =
 * lebih berisiko, kecuali fitur yang arahnya terbalik). Fitur yang paling menonjol (persentil
 * >= ambang) ditampilkan, diurutkan dengan bobot Gini importance bila tersedia.
 * Ini penjelasan deskriptif, bukan klaim sebab-akibat. Murni PHP (tanpa Laravel) agar mudah diuji.
 */
class RiskExplainer
{
    /** Label bahasa Indonesia untuk 15 fitur (urutan = features.py). */
    public const LABELS = [
        'bulan' => 'Bulan',
        'minggu_ke_semester' => 'Minggu ke- dalam semester',
        'minggu_ke_bulan' => 'Minggu ke- dalam bulan',
        'absen_7h' => 'Tidak hadir 7 hari terakhir',
        'absen_14h' => 'Tidak hadir 14 hari terakhir',
        'absen_30h' => 'Tidak hadir 30 hari terakhir',
        'terlambat_30h' => 'Terlambat 30 hari terakhir',
        'alpa_30h' => 'Alpa 30 hari terakhir',
        'persen_hadir_semester' => 'Persentase hadir semester ini',
        'streak_absen_kini' => 'Absen berturut-turut saat ini',
        'streak_terpanjang_30h' => 'Absen berturut-turut terpanjang (30 hari)',
        'rasio_absen_senin_jumat' => 'Porsi absen pada Senin/Jumat',
        'hari_sejak_absen_terakhir' => 'Hari sejak absen terakhir',
        'tren_absen' => 'Perubahan absen (14 hari ini vs sebelumnya)',
        'skor_konsistensi_mingguan' => 'Konsistensi absen mingguan',
    ];

    /** +1 = nilai lebih tinggi berarti lebih berisiko; -1 = nilai lebih rendah berarti lebih berisiko. */
    public const ARAH = [
        'absen_7h' => 1, 'absen_14h' => 1, 'absen_30h' => 1,
        'terlambat_30h' => 1, 'alpa_30h' => 1,
        'streak_absen_kini' => 1, 'streak_terpanjang_30h' => 1,
        'rasio_absen_senin_jumat' => 1, 'tren_absen' => 1,
        'persen_hadir_semester' => -1, 'hari_sejak_absen_terakhir' => -1,
    ];

    public static function label(string $fitur): string
    {
        return self::LABELS[$fitur] ?? $fitur;
    }

    /**
     * Persentil "mid-rank" (0..1) nilai $v di antara $populasi.
     */
    public static function percentile(float $v, array $populasi): float
    {
        $n = count($populasi);
        if ($n === 0) {
            return 0.5;
        }
        $less = 0;
        $equal = 0;
        foreach ($populasi as $x) {
            if ($x < $v) {
                $less++;
            } elseif ($x == $v) {
                $equal++;
            }
        }

        return ($less + 0.5 * $equal) / $n;
    }

    public static function median(array $values): float
    {
        $n = count($values);
        if ($n === 0) {
            return 0.0;
        }
        sort($values);
        $mid = intdiv($n, 2);

        return $n % 2 ? (float) $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }

    /**
     * @param array<string,float|int> $fitur      fitur siswa (dari kolom predictions.fitur)
     * @param array<int,array>        $populasi   daftar fitur semua siswa pada tanggal acuan yang sama
     * @param array<string,float>     $bobot      bobot per fitur (mis. Gini importance); kosong = sama rata
     * @return array<int,array{fitur:string,label:string,nilai:float,median:float,persentil:int,teks:string}>
     */
    public static function explain(array $fitur, array $populasi, array $bobot = [], float $ambang = 0.75, int $maks = 4): array
    {
        $out = [];
        foreach (self::ARAH as $nama => $arah) {
            if (! array_key_exists($nama, $fitur) || ! is_numeric($fitur[$nama])) {
                continue;
            }
            $kolom = [];
            foreach ($populasi as $p) {
                if (isset($p[$nama]) && is_numeric($p[$nama])) {
                    $kolom[] = (float) $p[$nama];
                }
            }
            if (count($kolom) < 5) {
                continue;
            }
            $nilai = (float) $fitur[$nama];
            $pct = self::percentile($nilai, $kolom);
            $skor = $arah > 0 ? $pct : 1 - $pct;          // 1 = sangat berisiko dibanding populasi
            if ($skor < $ambang) {
                continue;
            }
            $med = self::median($kolom);
            $persen = (int) round($skor * 100);
            $out[] = [
                'fitur' => $nama,
                'label' => self::label($nama),
                'nilai' => round($nilai, 2),
                'median' => round($med, 2),
                'persentil' => $persen,
                'skor' => $skor * ($bobot[$nama] ?? 1.0),
                'teks' => sprintf(
                    '%s: %s (median siswa lain %s) - %s dari %d%% siswa lain',
                    self::label($nama),
                    self::fmt($nilai),
                    self::fmt($med),
                    $arah > 0 ? 'lebih tinggi' : 'lebih rendah',
                    $persen
                ),
            ];
        }
        usort($out, fn ($a, $b) => $b['skor'] <=> $a['skor']);
        $out = array_slice($out, 0, $maks);

        return array_map(function ($r) {
            unset($r['skor']);

            return $r;
        }, $out);
    }

    private static function fmt(float $x): string
    {
        return rtrim(rtrim(number_format($x, 2, ',', ''), '0'), ',');
    }
}
