<?php

namespace Tests\Feature\Ews;

use App\Models\Attendance;
use App\Models\Prediction;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Jalankan:  php artisan test --filter=AnalyticsTest
 */
class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const TGL = '2026-06-12';

    private SchoolClass $kelasA;
    private SchoolClass $kelasB;
    private array $a = [];
    private array $b = [];
    private User $admin;
    private User $waliA;
    private User $waliB;

    protected function setUp(): void
    {
        parent::setUp();
        // pastikan file importance tidak ada (kecuali diuji khusus)
        config(['ews.importance_path' => sys_get_temp_dir() . '/tidak_ada_' . uniqid() . '.csv']);

        $this->kelasA = SchoolClass::create(['nama_kelas' => 'X TKJ', 'tingkat' => 'X', 'jurusan' => 'TKJ']);
        $this->kelasB = SchoolClass::create(['nama_kelas' => 'X RPL', 'tingkat' => 'X', 'jurusan' => 'RPL']);

        foreach (['Ani', 'Budi', 'Citra', 'Dina', 'Edo', 'Feri'] as $i => $n) {
            $this->a[] = Student::create(['nis' => "A$i", 'nama' => $n, 'jenis_kelamin' => 'P', 'class_id' => $this->kelasA->id]);
        }
        foreach (['Gita', 'Hadi'] as $i => $n) {
            $this->b[] = Student::create(['nis' => "B$i", 'nama' => $n, 'jenis_kelamin' => 'L', 'class_id' => $this->kelasB->id]);
        }

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->waliA = User::factory()->create(['role' => 'wali_kelas', 'class_id' => $this->kelasA->id]);
        $this->waliB = User::factory()->create(['role' => 'wali_kelas', 'class_id' => $this->kelasB->id]);

        // Ani menonjol pada 3 fitur; siswa lain identik (persentil 0.5 -> tidak menonjol)
        foreach (array_merge($this->a, $this->b) as $s) {
            $ani = $s->nama === 'Ani';
            Prediction::create([
                'student_id' => $s->id,
                'tanggal_ref' => self::TGL,
                'probabilitas' => $ani ? 0.80 : 0.05,
                'risiko' => $ani ? 'Tinggi' : 'Rendah',
                'model_version' => 'v1',
                'fitur' => [
                    'absen_7h' => $ani ? 4 : 0,
                    'streak_absen_kini' => $ani ? 3 : 0,
                    'persen_hadir_semester' => $ani ? 0.5 : 0.95,
                    'absen_14h' => 0, 'absen_30h' => 0, 'terlambat_30h' => 0, 'alpa_30h' => 0,
                    'streak_terpanjang_30h' => 0, 'rasio_absen_senin_jumat' => 0,
                    'hari_sejak_absen_terakhir' => 30, 'tren_absen' => 0,
                ],
            ]);
        }
    }

    public function test_guest_diarahkan_ke_login(): void
    {
        $this->get('/analitik')->assertRedirect('/login');
        $this->get('/siswa/' . $this->a[0]->id)->assertRedirect('/login');
    }

    public function test_admin_melihat_semua_kelas(): void
    {
        $this->actingAs($this->admin)->get('/analitik')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Analitik/Index')
                ->has('per_kelas', 2)
                ->where('total_risiko.Tinggi', 1)
                ->where('total_risiko.Rendah', 7)
                ->where('tanggal', self::TGL)
                ->has('teratas', 8)
                ->where('teratas.0.nama', 'Ani')
                ->where('importance', fn ($v) => $v === null)
                ->has('riwayat', 1));
    }

    public function test_wali_kelas_hanya_melihat_kelas_sendiri(): void
    {
        $this->actingAs($this->waliB)->get('/analitik')
            ->assertInertia(fn (Assert $p) => $p
                ->has('per_kelas', 1)
                ->where('per_kelas.0.nama_kelas', 'X RPL')
                ->where('total_risiko.Tinggi', 0)
                ->has('teratas', 2)
                ->has('classes', 1));
    }

    public function test_filter_kelas_di_luar_hak_akses_diabaikan(): void
    {
        $this->actingAs($this->waliB)->get('/analitik?kelas=' . $this->kelasA->id)
            ->assertInertia(fn (Assert $p) => $p->where('filters.kelas', fn ($v) => $v === null));
    }

    public function test_tren_mingguan_dihitung_benar(): void
    {
        // Senin 2026-06-08: 6 siswa kelas A, 3 Alpa -> 50%
        foreach ($this->a as $i => $s) {
            Attendance::create(['student_id' => $s->id, 'tanggal' => '2026-06-08', 'status' => $i < 3 ? 'Alpa' : 'Hadir']);
        }
        // Selasa 2026-06-09 (minggu sama): semua hadir -> total minggu 12, absen 3 -> 25%
        foreach ($this->a as $s) {
            Attendance::create(['student_id' => $s->id, 'tanggal' => '2026-06-09', 'status' => 'Hadir']);
        }

        $this->actingAs($this->admin)->get('/analitik?kelas=' . $this->kelasA->id)
            ->assertInertia(fn (Assert $p) => $p
                ->has('tren', 1)
                ->where('tren.0.minggu', '2026-06-08')
                ->where('tren.0.persen_absen', fn ($v) => abs($v - 25.0) < 0.01));
    }

    public function test_feature_importance_dibaca_dari_csv(): void
    {
        $f = sys_get_temp_dir() . '/imp_' . uniqid() . '.csv';
        file_put_contents($f, ",gini,permutation_PR_AUC\nabsen_7h,0.20,0.02\npersen_hadir_semester,0.40,0.06\n");
        config(['ews.importance_path' => $f]);

        $this->actingAs($this->admin)->get('/analitik')
            ->assertInertia(fn (Assert $p) => $p->has('importance', 2)->where('importance.0.fitur', 'persen_hadir_semester'));

        unlink($f);
    }

    public function test_detail_siswa_menjelaskan_faktor(): void
    {
        $ani = $this->a[0];
        $this->actingAs($this->admin)->get('/siswa/' . $ani->id)
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Siswa/Show')
                ->where('student.nama', 'Ani')
                ->where('terbaru.risiko', 'Tinggi')
                ->has('riwayat', 1)
                ->has('fitur', 15)
                ->where('penjelasan', fn ($v) => collect($v)->pluck('fitur')->sort()->values()->all()
                    === ['absen_7h', 'persen_hadir_semester', 'streak_absen_kini'])
                ->missing('student.email_wali')
                ->missing('student.telegram_chat_id'));
    }

    public function test_siswa_biasa_tanpa_faktor_menonjol(): void
    {
        $this->actingAs($this->admin)->get('/siswa/' . $this->a[1]->id)
            ->assertInertia(fn (Assert $p) => $p->has('penjelasan', 0));
    }

    public function test_wali_kelas_tidak_boleh_membuka_siswa_kelas_lain(): void
    {
        $this->actingAs($this->waliB)->get('/siswa/' . $this->a[0]->id)->assertForbidden();
        $this->actingAs($this->waliA)->get('/siswa/' . $this->a[0]->id)->assertOk();
    }

    public function test_id_siswa_tidak_valid(): void
    {
        $this->actingAs($this->admin)->get('/siswa/abc')->assertNotFound();
        $this->actingAs($this->admin)->get('/siswa/999999')->assertNotFound();
    }
}
