<?php

namespace Tests\Feature\Ews;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Jalankan:  php artisan test --filter=MasterDataTest
 */
class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $bk;
    private User $wali;
    private SchoolClass $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kelas = SchoolClass::create(['nama_kelas' => 'X TKJ', 'tingkat' => 'X', 'jurusan' => 'TKJ']);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->bk = User::factory()->create(['role' => 'guru_bk']);
        $this->wali = User::factory()->create(['role' => 'wali_kelas', 'class_id' => $this->kelas->id]);
    }

    private function csv(string $isi): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('siswa.csv', $isi);
    }

    public function test_wali_kelas_dan_tamu_ditolak(): void
    {
        $urls = ['/master/kelas', '/master/siswa', '/master/libur'];

        // Tamu dicek lebih dulu, sebelum ada actingAs (user tetap login di instance yang sama).
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach ($urls as $url) {
            $this->actingAs($this->wali)->get($url)->assertForbidden();
            $this->actingAs($this->bk)->get($url)->assertOk();
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
    }

    public function test_kelas_tambah_ubah_hapus(): void
    {
        $this->actingAs($this->admin)->post('/master/kelas', ['nama_kelas' => 'X RPL', 'tingkat' => 'X', 'jurusan' => 'RPL'])
            ->assertSessionHas('success');
        $rpl = SchoolClass::where('nama_kelas', 'X RPL')->firstOrFail();

        $this->actingAs($this->admin)->post('/master/kelas', ['nama_kelas' => 'X RPL', 'tingkat' => 'X', 'jurusan' => 'RPL'])
            ->assertSessionHasErrors('nama_kelas');

        $this->actingAs($this->admin)->put("/master/kelas/{$rpl->id}", ['nama_kelas' => 'X RPL 1', 'tingkat' => 'X', 'jurusan' => 'RPL'])
            ->assertSessionHas('success');
        $this->assertSame('X RPL 1', $rpl->fresh()->nama_kelas);

        $this->actingAs($this->admin)->delete("/master/kelas/{$rpl->id}")->assertSessionHas('success');
        $this->assertNull(SchoolClass::find($rpl->id));
    }

    public function test_kelas_berisi_siswa_atau_wali_tidak_bisa_dihapus(): void
    {
        // kelas X TKJ punya wali -> ditolak
        $this->actingAs($this->admin)->delete("/master/kelas/{$this->kelas->id}")->assertSessionHas('error');
        $this->assertNotNull(SchoolClass::find($this->kelas->id));

        $lain = SchoolClass::create(['nama_kelas' => 'X AKL', 'tingkat' => 'X', 'jurusan' => 'AKL']);
        Student::create(['nis' => '1', 'nama' => 'Ani', 'jenis_kelamin' => 'P', 'class_id' => $lain->id]);
        $this->actingAs($this->admin)->delete("/master/kelas/{$lain->id}")->assertSessionHas('error');
        $this->assertNotNull(SchoolClass::find($lain->id));
    }

    public function test_siswa_tambah_ubah_dan_nis_unik(): void
    {
        $data = ['nis' => '20260001', 'nama' => 'Ani Rahayu', 'jenis_kelamin' => 'P', 'class_id' => $this->kelas->id];

        $this->actingAs($this->bk)->post('/master/siswa', $data)->assertRedirect('/master/siswa');
        $s = Student::where('nis', '20260001')->firstOrFail();

        $this->actingAs($this->bk)->post('/master/siswa', $data)->assertSessionHasErrors('nis');

        $this->actingAs($this->bk)->put("/master/siswa/{$s->id}", array_merge($data, ['nama' => 'Ani R.']))
            ->assertRedirect('/master/siswa');
        $this->assertSame('Ani R.', $s->fresh()->nama);
    }

    public function test_siswa_dengan_absensi_tidak_bisa_dihapus(): void
    {
        $s = Student::create(['nis' => '1', 'nama' => 'Ani', 'jenis_kelamin' => 'P', 'class_id' => $this->kelas->id]);
        $kosong = Student::create(['nis' => '2', 'nama' => 'Budi', 'jenis_kelamin' => 'L', 'class_id' => $this->kelas->id]);
        Attendance::create(['student_id' => $s->id, 'tanggal' => '2026-06-12', 'status' => 'Hadir']);

        $this->actingAs($this->admin)->delete("/master/siswa/{$s->id}")->assertSessionHas('error');
        $this->assertNotNull(Student::find($s->id));

        $this->actingAs($this->admin)->delete("/master/siswa/{$kosong->id}")->assertSessionHas('success');
        $this->assertNull(Student::find($kosong->id));
    }

    public function test_impor_csv_berhasil_dan_memperbarui_nis_yang_sama(): void
    {
        $isi = "nis,nama,jenis_kelamin,kelas\n1,Ani,P,X TKJ\n2,Budi,L,X TKJ\n";
        $this->actingAs($this->admin)->post('/master/siswa/impor', ['file' => $this->csv($isi)])
            ->assertSessionHas('success');
        $this->assertSame(2, Student::count());

        $this->actingAs($this->admin)->post('/master/siswa/impor', ['file' => $this->csv("nis,nama,jenis_kelamin,kelas\n1,Ani Baru,P,X TKJ\n")]);
        $this->assertSame(2, Student::count());
        $this->assertSame('Ani Baru', Student::where('nis', '1')->first()->nama);
    }

    public function test_impor_titik_koma_dan_bom_diterima(): void
    {
        $isi = "\xEF\xBB\xBFnis;nama;jenis_kelamin;kelas\n7;Citra;p;X TKJ\n";
        $this->actingAs($this->admin)->post('/master/siswa/impor', ['file' => $this->csv($isi)])->assertSessionHas('success');
        $this->assertSame('P', Student::where('nis', '7')->first()->jenis_kelamin);
    }

    public function test_impor_dengan_baris_salah_dibatalkan_seluruhnya(): void
    {
        $isi = "nis,nama,jenis_kelamin,kelas\n1,Ani,P,X TKJ\n2,Budi,X,X TKJ\n3,Dodi,L,KELAS TIDAK ADA\n1,Dobel,L,X TKJ\n";
        $this->actingAs($this->admin)->post('/master/siswa/impor', ['file' => $this->csv($isi)])
            ->assertSessionHas('import_errors', fn($e) => count($e) === 3);
        $this->assertSame(0, Student::count());
    }

    public function test_impor_tanpa_kolom_wajib_ditolak(): void
    {
        $this->actingAs($this->admin)->post('/master/siswa/impor', ['file' => $this->csv("nama,kelas\nAni,X TKJ\n")])
            ->assertSessionHas('import_errors');
        $this->assertSame(0, Student::count());
    }

    public function test_template_csv_dapat_diunduh(): void
    {
        $this->actingAs($this->admin)->get('/master/siswa/template')
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_hari_libur_tambah_unik_dan_hapus(): void
    {
        $this->actingAs($this->admin)->post('/master/libur', ['tanggal' => '2026-08-17', 'keterangan' => 'HUT RI'])
            ->assertSessionHas('success');
        $this->actingAs($this->admin)->post('/master/libur', ['tanggal' => '2026-08-17', 'keterangan' => 'Dobel'])
            ->assertSessionHasErrors('tanggal');

        $h = Holiday::firstOrFail();
        $this->actingAs($this->admin)->put("/master/libur/{$h->id}", ['tanggal' => '2026-08-17', 'keterangan' => 'HUT Kemerdekaan RI'])
            ->assertSessionHas('success');
        $this->assertSame('HUT Kemerdekaan RI', $h->fresh()->keterangan);

        $this->actingAs($this->admin)->delete("/master/libur/{$h->id}")->assertSessionHas('success');
        $this->assertSame(0, Holiday::count());
    }
}
