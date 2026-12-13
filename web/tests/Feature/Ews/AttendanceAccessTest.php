<?php

namespace Tests\Feature\Ews;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Pengujian fungsional (black box) modul absensi & hak akses.
 * Jalankan:  php artisan test --filter=AttendanceAccessTest
 */
class AttendanceAccessTest extends TestCase
{
    use RefreshDatabase;

    private SchoolClass $kelasA;
    private SchoolClass $kelasB;
    private User $admin;
    private User $bk;
    private User $waliA;
    private array $siswaA = [];
    private array $siswaB = [];

    // Senin, 8 Juni 2026 = hari sekolah; 6 Juni 2026 = Sabtu
    private const SENIN = '2026-06-08';
    private const SABTU = '2026-06-06';

    protected function setUp(): void
    {
        parent::setUp();

        $this->kelasA = SchoolClass::create(['nama_kelas' => 'X TKJ', 'tingkat' => 'X', 'jurusan' => 'TKJ']);
        $this->kelasB = SchoolClass::create(['nama_kelas' => 'X RPL', 'tingkat' => 'X', 'jurusan' => 'RPL']);

        foreach (['Ani', 'Budi', 'Citra'] as $i => $n) {
            $this->siswaA[] = Student::create([
                'nis' => 'A' . $i, 'nama' => $n, 'jenis_kelamin' => 'L', 'class_id' => $this->kelasA->id,
            ]);
        }
        foreach (['Dodi', 'Eka'] as $i => $n) {
            $this->siswaB[] = Student::create([
                'nis' => 'B' . $i, 'nama' => $n, 'jenis_kelamin' => 'P', 'class_id' => $this->kelasB->id,
            ]);
        }

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->bk = User::factory()->create(['role' => 'guru_bk']);
        $this->waliA = User::factory()->create(['role' => 'wali_kelas', 'class_id' => $this->kelasA->id]);
    }

    private function payload(array $students, string $status = 'Hadir', string $tanggal = self::SENIN, ?int $kelas = null): array
    {
        return [
            'kelas' => $kelas ?? $students[0]->class_id,
            'tanggal' => $tanggal,
            'records' => array_map(fn ($s) => [
                'student_id' => $s->id, 'status' => $status, 'jam_masuk' => '', 'keterangan' => '',
            ], $students),
        ];
    }

    public function test_guest_diarahkan_ke_login(): void
    {
        $this->get('/absensi')->assertRedirect('/login');
        $this->get('/siswa')->assertRedirect('/login');
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_dashboard_dapat_dibuka_semua_peran(): void
    {
        foreach ([$this->admin, $this->bk, $this->waliA] as $user) {
            $this->actingAs($user)->get('/dashboard')
                ->assertOk()
                ->assertInertia(fn (Assert $p) => $p->component('Dashboard'));
        }
    }

    public function test_wali_kelas_hanya_melihat_kelas_sendiri(): void
    {
        $this->actingAs($this->waliA)->get('/absensi?tanggal=' . self::SENIN)
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Absensi/Index')
                ->where('kelas', $this->kelasA->id)
                ->has('classes', 1)
                ->has('students', 3));
    }

    public function test_wali_kelas_tidak_boleh_membuka_kelas_lain(): void
    {
        $this->actingAs($this->waliA)->get('/absensi?kelas=' . $this->kelasB->id)->assertForbidden();
    }

    public function test_admin_dan_guru_bk_dapat_membuka_kelas_mana_pun(): void
    {
        foreach ([$this->admin, $this->bk] as $user) {
            $this->actingAs($user)->get('/absensi?kelas=' . $this->kelasB->id . '&tanggal=' . self::SENIN)
                ->assertOk()
                ->assertInertia(fn (Assert $p) => $p->has('classes', 2)->has('students', 2));
        }
    }

    public function test_simpan_kehadiran_lalu_simpan_ulang_tidak_menggandakan(): void
    {
        $this->actingAs($this->waliA);

        $this->post('/absensi', $this->payload($this->siswaA, 'Hadir'))->assertSessionHasNoErrors();
        $this->assertSame(3, Attendance::count());

        // simpan ulang dengan status berbeda -> diperbarui, bukan duplikat
        $this->post('/absensi', $this->payload($this->siswaA, 'Sakit'))->assertSessionHasNoErrors();
        $this->assertSame(3, Attendance::count());
        $this->assertSame(3, Attendance::where('status', 'Sakit')->count());
        $this->assertSame($this->waliA->id, Attendance::first()->recorded_by);
    }

    public function test_jam_masuk_hanya_disimpan_untuk_hadir_atau_terlambat(): void
    {
        $this->actingAs($this->waliA);
        $p = $this->payload($this->siswaA, 'Hadir');
        $p['records'][0]['status'] = 'Terlambat';
        $p['records'][0]['jam_masuk'] = '07:25';
        $p['records'][1]['status'] = 'Alpa';
        $p['records'][1]['jam_masuk'] = '07:00'; // harus dibuang

        $this->post('/absensi', $p)->assertSessionHasNoErrors();

        $this->assertStringStartsWith('07:25', Attendance::where('student_id', $this->siswaA[0]->id)->first()->jam_masuk);
        $this->assertNull(Attendance::where('student_id', $this->siswaA[1]->id)->first()->jam_masuk);
    }

    public function test_wali_kelas_tidak_boleh_menyimpan_untuk_kelas_lain(): void
    {
        $this->actingAs($this->waliA)
            ->post('/absensi', $this->payload($this->siswaB, 'Hadir'))
            ->assertForbidden();
        $this->assertSame(0, Attendance::count());
    }

    public function test_siswa_kelas_lain_tidak_boleh_dicampur(): void
    {
        $campur = [$this->siswaA[0], $this->siswaB[0]];
        $this->actingAs($this->admin)
            ->post('/absensi', $this->payload($campur, 'Hadir', self::SENIN, $this->kelasA->id))
            ->assertSessionHasErrors('records');
        $this->assertSame(0, Attendance::count());
    }

    public function test_menolak_akhir_pekan(): void
    {
        $this->actingAs($this->waliA)
            ->post('/absensi', $this->payload($this->siswaA, 'Hadir', self::SABTU))
            ->assertSessionHasErrors('tanggal');
    }

    public function test_menolak_hari_libur(): void
    {
        Holiday::create(['tanggal' => self::SENIN, 'keterangan' => 'Libur uji']);
        $this->actingAs($this->waliA)
            ->post('/absensi', $this->payload($this->siswaA, 'Hadir', self::SENIN))
            ->assertSessionHasErrors('tanggal');
    }

    public function test_menolak_tanggal_masa_depan_dan_status_tidak_valid(): void
    {
        $this->actingAs($this->waliA)
            ->post('/absensi', $this->payload($this->siswaA, 'Hadir', now()->addYear()->toDateString()))
            ->assertSessionHasErrors('tanggal');

        $this->actingAs($this->waliA)
            ->post('/absensi', $this->payload($this->siswaA, 'Bolos'))
            ->assertSessionHasErrors('records.0.status');
    }

    public function test_halaman_siswa_dibatasi_per_peran(): void
    {
        $this->actingAs($this->waliA)->get('/siswa')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Siswa/Index')->has('students.data', 3));

        $this->actingAs($this->admin)->get('/siswa')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('students.data', 5));

        $this->actingAs($this->admin)->get('/siswa?q=Dodi')
            ->assertInertia(fn (Assert $p) => $p->has('students.data', 1));
    }
}
