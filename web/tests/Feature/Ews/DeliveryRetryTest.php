<?php

namespace Tests\Feature\Ews;

use App\Models\AlertLog;
use App\Models\Prediction;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Jalankan:  php artisan test --filter=DeliveryRetryTest
 */
class DeliveryRetryTest extends TestCase
{
    use RefreshDatabase;

    private const TGL = '2026-06-12';

    private User $admin;
    private User $bk;
    private User $wali;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ews.telegram_token' => 'TESTTOKEN', 'mail.default' => 'array']);

        $kelas = SchoolClass::create(['nama_kelas' => 'X TKJ', 'tingkat' => 'X', 'jurusan' => 'TKJ']);
        $s = Student::create(['nis' => '1', 'nama' => 'Ani', 'jenis_kelamin' => 'P', 'class_id' => $kelas->id]);
        Prediction::create([
            'student_id' => $s->id, 'tanggal_ref' => self::TGL, 'probabilitas' => 0.8,
            'risiko' => 'Tinggi', 'model_version' => 'v1', 'fitur' => [],
        ]);

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->bk = User::factory()->create(['role' => 'guru_bk', 'telegram_chat_id' => '111']);
        $this->wali = User::factory()->create(['role' => 'wali_kelas', 'class_id' => $kelas->id]);

        AlertLog::create(['user_id' => $this->bk->id, 'tanggal_ref' => self::TGL, 'channel' => 'database', 'status' => 'terkirim', 'jumlah_siswa' => 1]);
        AlertLog::create(['user_id' => $this->bk->id, 'tanggal_ref' => self::TGL, 'channel' => 'email', 'status' => 'terkirim', 'jumlah_siswa' => 1]);
        AlertLog::create(['user_id' => $this->bk->id, 'tanggal_ref' => self::TGL, 'channel' => 'telegram', 'status' => 'gagal', 'jumlah_siswa' => 1, 'pesan' => 'timeout']);
    }

    public function test_jumlah_yang_dapat_diulang_ditampilkan(): void
    {
        $this->actingAs($this->admin)->get('/pengiriman')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('dapat_diulang', 1));

        $this->actingAs($this->wali)->get('/pengiriman')
            ->assertInertia(fn (Assert $p) => $p->where('dapat_diulang', 0));
    }

    public function test_kirim_ulang_hanya_mengulang_yang_gagal(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $this->actingAs($this->bk)->post('/pengiriman/kirim-ulang', ['tanggal' => self::TGL])
            ->assertSessionHas('success');

        Http::assertSentCount(1);
        $this->assertSame(2, AlertLog::where('channel', 'telegram')->count());
        $this->assertSame('terkirim', AlertLog::where('channel', 'telegram')->orderByDesc('id')->first()->status);
        $this->assertSame(1, AlertLog::where('channel', 'email')->count());      // tidak dikirim ganda
        $this->assertSame(1, AlertLog::where('channel', 'database')->count());
    }

    public function test_kirim_ulang_yang_masih_gagal_menampilkan_error(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 500)]);

        $this->actingAs($this->admin)->post('/pengiriman/kirim-ulang', ['tanggal' => self::TGL])
            ->assertSessionHas('error');
        $this->assertSame('gagal', AlertLog::where('channel', 'telegram')->orderByDesc('id')->first()->status);
    }

    public function test_tidak_ada_yang_perlu_diulang(): void
    {
        AlertLog::where('channel', 'telegram')->update(['status' => 'terkirim']);

        $this->actingAs($this->admin)->post('/pengiriman/kirim-ulang', ['tanggal' => self::TGL])
            ->assertSessionHas('success');
        $this->assertSame(3, AlertLog::count());
    }

    public function test_wali_kelas_tidak_boleh_kirim_ulang_atau_uji(): void
    {
        $this->actingAs($this->wali)->post('/pengiriman/kirim-ulang', ['tanggal' => self::TGL])->assertForbidden();
        $this->actingAs($this->wali)->post('/pengiriman/uji', ['kanal' => 'email'])->assertForbidden();
    }

    public function test_uji_telegram_berhasil_dan_gagal_tanpa_chat_id(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $this->actingAs($this->bk)->post('/pengiriman/uji', ['kanal' => 'telegram'])->assertSessionHas('success');
        Http::assertSentCount(1);

        $this->actingAs($this->admin)->post('/pengiriman/uji', ['kanal' => 'telegram'])->assertSessionHas('error');
    }

    public function test_uji_email_pada_mode_log_atau_array_diberi_peringatan(): void
    {
        $this->actingAs($this->admin)->post('/pengiriman/uji', ['kanal' => 'email'])
            ->assertSessionHas('error');
    }

    public function test_kanal_uji_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->admin)->post('/pengiriman/uji', ['kanal' => 'sms'])->assertSessionHasErrors('kanal');
    }

    public function test_akun_nonaktif_tidak_menerima_ringkasan(): void
    {
        $this->bk->forceFill(['is_active' => false])->save();
        AlertLog::query()->delete();

        $s = app(\App\Services\AlertService::class);
        $s->sendHighRiskDigest(new \App\Models\PredictionRun(['tanggal_ref' => self::TGL]));

        $this->assertSame(0, AlertLog::where('user_id', $this->bk->id)->count());     // nonaktif: tidak dikirimi
        $this->assertSame(3, AlertLog::where('user_id', $this->wali->id)->count());   // aktif: tiga kanal dicatat
    }
}
