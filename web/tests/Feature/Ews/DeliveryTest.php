<?php

namespace Tests\Feature\Ews;

use App\Models\AlertLog;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Jalankan:  php artisan test --filter=DeliveryTest
 */
class DeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const TGL = '2026-06-12';

    private User $admin;
    private User $bk;
    private User $waliA;
    private User $waliB;

    protected function setUp(): void
    {
        parent::setUp();
        $a = SchoolClass::create(['nama_kelas' => 'X TKJ', 'tingkat' => 'X', 'jurusan' => 'TKJ']);
        $b = SchoolClass::create(['nama_kelas' => 'X RPL', 'tingkat' => 'X', 'jurusan' => 'RPL']);

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->bk = User::factory()->create(['role' => 'guru_bk', 'telegram_chat_id' => '111']);
        $this->waliA = User::factory()->create(['role' => 'wali_kelas', 'class_id' => $a->id]);
        $this->waliB = User::factory()->create(['role' => 'wali_kelas', 'class_id' => $b->id]);

        foreach ([$this->bk, $this->waliA, $this->waliB] as $u) {
            AlertLog::create(['user_id' => $u->id, 'tanggal_ref' => self::TGL, 'channel' => 'database', 'status' => 'terkirim', 'jumlah_siswa' => 3]);
            AlertLog::create(['user_id' => $u->id, 'tanggal_ref' => self::TGL, 'channel' => 'email', 'status' => 'terkirim', 'jumlah_siswa' => 3]);
        }
        AlertLog::create(['user_id' => $this->waliA->id, 'tanggal_ref' => self::TGL, 'channel' => 'telegram', 'status' => 'dilewati', 'jumlah_siswa' => 3, 'pesan' => 'Pengguna belum punya telegram_chat_id.']);
        AlertLog::create(['user_id' => $this->bk->id, 'tanggal_ref' => self::TGL, 'channel' => 'telegram', 'status' => 'gagal', 'jumlah_siswa' => 3, 'pesan' => 'timeout']);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/pengiriman')->assertRedirect('/login');
    }

    public function test_admin_melihat_semua_log_dan_kesiapan_kanal(): void
    {
        $this->actingAs($this->admin)->get('/pengiriman')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Pengiriman/Index')
                ->where('tanggal', self::TGL)
                ->where('logs.total', 8)
                ->where('summary.telegram.gagal', 1)
                ->where('summary.telegram.dilewati', 1)
                ->where('summary.email.terkirim', 3)
                ->has('kesiapan')
                ->where('kesiapan.penerima_total', 3)
                ->has('kesiapan.tanpa_chat_id', 2)
                ->missing('kesiapan.telegram_token_value'));
    }

    public function test_wali_hanya_melihat_log_miliknya_tanpa_kesiapan_kanal(): void
    {
        $this->actingAs($this->waliA)->get('/pengiriman')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('logs.total', 3)
                ->where('kesiapan', null)
                ->where('logs.data.0.penerima', $this->waliA->name));
    }

    public function test_wali_tidak_bisa_melihat_log_wali_lain_lewat_filter(): void
    {
        $r = $this->actingAs($this->waliB)->get('/pengiriman?kanal=telegram');
        $r->assertOk()->assertInertia(fn (Assert $p) => $p->where('logs.total', 0));
    }

    public function test_filter_kanal_dan_status(): void
    {
        $this->actingAs($this->bk)->get('/pengiriman?kanal=telegram&status=gagal')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('logs.total', 1)
                ->where('logs.data.0.pesan', 'timeout'));
    }

    public function test_nilai_filter_tidak_valid_diabaikan(): void
    {
        $this->actingAs($this->admin)->get('/pengiriman?kanal=sms&status=apa&tanggal=1999-01-01')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('tanggal', self::TGL)
                ->where('filters.kanal', null)
                ->where('filters.status', null)
                ->where('logs.total', 8));
    }

    public function test_halaman_kosong_tanpa_log(): void
    {
        AlertLog::query()->delete();
        $this->actingAs($this->admin)->get('/pengiriman')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('tanggal', null)->where('logs.total', 0));
    }
}
