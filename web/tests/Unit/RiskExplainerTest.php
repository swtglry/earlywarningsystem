<?php

namespace Tests\Unit;

use App\Services\FeatureImportance;
use App\Services\RiskExplainer;
use PHPUnit\Framework\TestCase;

class RiskExplainerTest extends TestCase
{
    private function populasi(): array
    {
        $p = [];
        for ($i = 0; $i < 9; $i++) {
            $p[] = ['absen_7h' => 0, 'persen_hadir_semester' => 0.95, 'hari_sejak_absen_terakhir' => 30, 'streak_absen_kini' => 0];
        }
        $p[] = ['absen_7h' => 4, 'persen_hadir_semester' => 0.5, 'hari_sejak_absen_terakhir' => 1, 'streak_absen_kini' => 3];

        return $p;
    }

    public function test_persentil_midrank(): void
    {
        $this->assertEqualsWithDelta(0.5, RiskExplainer::percentile(5, [5, 5, 5, 5]), 1e-9);
        $this->assertEqualsWithDelta(0.95, RiskExplainer::percentile(9, [1, 2, 3, 4, 5, 6, 7, 8, 8, 8]), 0.2);
        $this->assertEqualsWithDelta(0.5, RiskExplainer::percentile(1, []), 1e-9);
    }

    public function test_siswa_berisiko_mendapat_faktor_searah_risiko(): void
    {
        $pop = $this->populasi();
        $hasil = RiskExplainer::explain($pop[9], $pop);
        $nama = array_column($hasil, 'fitur');

        $this->assertContains('absen_7h', $nama);
        $this->assertContains('persen_hadir_semester', $nama);       // arah terbalik: rendah = berisiko
        $this->assertContains('hari_sejak_absen_terakhir', $nama);   // arah terbalik
        $this->assertLessThanOrEqual(4, count($hasil));
        foreach ($hasil as $r) {
            $this->assertGreaterThanOrEqual(75, $r['persentil']);
            $this->assertStringContainsString($r['label'], $r['teks']);
        }
    }

    public function test_siswa_biasa_tidak_mendapat_faktor(): void
    {
        $pop = $this->populasi();
        $this->assertSame([], RiskExplainer::explain($pop[0], $pop));
    }

    public function test_populasi_terlalu_kecil_dilewati(): void
    {
        $this->assertSame([], RiskExplainer::explain(['absen_7h' => 9], [['absen_7h' => 0], ['absen_7h' => 1]]));
    }

    public function test_bobot_mengubah_urutan_dan_batas_maks(): void
    {
        $pop = $this->populasi();
        $hasil = RiskExplainer::explain($pop[9], $pop, ['persen_hadir_semester' => 1.0, 'absen_7h' => 0.1, 'hari_sejak_absen_terakhir' => 0.2, 'streak_absen_kini' => 0.3], 0.75, 2);
        $this->assertCount(2, $hasil);
        $this->assertSame('persen_hadir_semester', $hasil[0]['fitur']);
    }

    public function test_membaca_feature_importance_csv(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($f, ",gini,permutation_PR_AUC\nabsen_7h,0.1,0.01\npersen_hadir_semester,0.3,0.05\nrusak,abc,0.1\n");
        $rows = FeatureImportance::read($f);
        unlink($f);

        $this->assertCount(2, $rows);                              // baris rusak dilewati
        $this->assertSame('persen_hadir_semester', $rows[0]['fitur']);   // urut Gini menurun
        $w = FeatureImportance::weights($rows);
        $this->assertEqualsWithDelta(1.0, $w['persen_hadir_semester'], 1e-9);
        $this->assertEqualsWithDelta(1 / 3, $w['absen_7h'], 1e-9);
        $this->assertNull(FeatureImportance::read('/tidak/ada.csv'));
    }
}
