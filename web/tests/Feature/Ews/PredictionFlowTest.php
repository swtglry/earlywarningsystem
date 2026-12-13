<?php

namespace Tests\Feature\Ews;

use App\Mail\HighRiskDigestMail;
use App\Models\AlertLog;
use App\Models\Attendance;
use App\Models\Prediction;
use App\Models\PredictionRun;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\RiskPredictionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Pengujian fungsional alur: Flask (dipalsukan) -> predictions -> level risiko -> notifikasi.
 * Jalankan:  php artisan test --filter=PredictionFlowTest
 */
class PredictionFlowTest extends TestCase
{
    use RefreshDatabase;

    private const TGL = '2026-06-12';

    private SchoolClass $kelasA;
    private SchoolClass $kelasB;
    private array $a = [];
    private array $b = [];
    private User $admin;
    private User $bk;
    private User $waliA;
    private User $waliB;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ews.telegram_token' => 'TESTTOKEN', 'ews.flask_url' => 'http://flask.test']);

        $this->kelasA = SchoolClass::create(['nama_kelas' => 'X TKJ', 'tingkat' => 'X', 'jurusan' => 'TKJ']);
        $this->kelasB = SchoolClass::create(['nama_kelas' => 'X RPL', 'tingkat' => 'X', 'jurusan' => 'RPL']);

        foreach (['Ani', 'Budi', 'Citra'] as $i => $n) {
            $this->a[] = Student::create(['nis' => "A$i", 'nama' => $n, 'jenis_kelamin' => 'P', 'class_id' => $this->kelasA->id]);
        }
        foreach (['Dodi', 'Eka'] as $i => $n) {
            $this->b[] = Student::create(['nis' => "B$i", 'nama' => $n, 'jenis_kelamin' => 'L', 'class_id' => $this->kelasB->id]);
        }

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->bk = User::factory()->create(['role' => 'guru_bk']);
        $this->waliA = User::factory()->create(['role' => 'wali_kelas', 'class_id' => $this->kelasA->id, 'telegram_chat_id' => '111']);
        $this->waliB = User::factory()->create(['role' => 'wali_kelas', 'class_id' => $this->kelasB->id]);
    }

    /** Palsukan respons Flask: 2 siswa Tinggi (Ani di kelas A, Dodi di kelas B). */
    private function fakeFlask(): void
    {
        Http::fake([
            '*/predict-batch' => Http::response([
                'ok' => true,
                'tanggal_ref' => self::TGL,
                'model_version' => 'v1',
                'peringatan' => [],
                'hasil' => [
                    ['student_id' => $this->a[0]->id, 'probabilitas' => 0.71, 'risiko' => 'Tinggi', 'fitur' => ['absen_7h' => 3]],
                    ['student_id' => $this->b[0]->id, 'probabilitas' => 0.40, 'risiko' => 'Tinggi', 'fitur' => ['absen_7h' => 2]],
                    ['student_id' => $this->a[1]->id, 'probabilitas' => 0.20, 'risiko' => 'Sedang', 'fitur' => []],
                    ['student_id' => $this->a[2]->id, 'probabilitas' => 0.05, 'risiko' => 'Rendah', 'fitur' => []],
                    ['student_id' => $this->b[1]->id, 'probabilitas' => 0.03, 'risiko' => 'Rendah', 'fitur' => []],
                ],
            ], 200),
            'api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);
    }

    private function service(): RiskPredictionService
    {
        return app(RiskPredictionService::class);
    }

    public function test_prediksi_disimpan_dan_tidak_menggandakan(): void
    {
        $this->fakeFlask();

        $run = $this->service()->run(self::TGL, $this->admin, false);

        $this->assertSame('selesai', $run->status);
        $this->assertSame(5, $run->jumlah_siswa);
        $this->assertSame([2, 1, 2], [$run->tinggi, $run->sedang, $run->rendah]);
        $this->assertSame(5, Prediction::count());
        $this->assertSame($this->admin->id, $run->triggered_by);

        $this->service()->run(self::TGL, $this->admin, false);   // jalankan ulang
        $this->assertSame(5, Prediction::count());                // upsert, bukan duplikat
        $this->assertSame(2, PredictionRun::count());
    }

    public function test_fitur_tersimpan_sebagai_json(): void
    {
        $this->fakeFlask();
        $this->service()->run(self::TGL, null, false);

        $p = Prediction::where('student_id', $this->a[0]->id)->first();
        $this->assertSame(3, $p->fitur['absen_7h']);
        $this->assertEquals(0.71, $p->probabilitas);
    }

    public function test_ringkasan_dikirim_sesuai_peran_dan_kanal(): void
    {
        $this->fakeFlask();
        Mail::fake();

        $run = $this->service()->run(self::TGL, $this->admin, true);

        // in-app: BK melihat 2 siswa, wali A 1 siswa, wali B 1 siswa, admin tidak menerima
        $this->assertSame(2, $this->bk->notifications()->first()->data['jumlah']);
        $this->assertSame(1, $this->waliA->notifications()->first()->data['jumlah']);
        $this->assertSame('Ani', $this->waliA->notifications()->first()->data['siswa'][0]['nama']);
        $this->assertSame(1, $this->waliB->notifications()->first()->data['jumlah']);
        $this->assertSame(0, $this->admin->notifications()->count());

        // email: 3 penerima
        Mail::assertSent(HighRiskDigestMail::class, 3);
        Mail::assertSent(HighRiskDigestMail::class, fn ($m) => $m->hasTo($this->waliA->email));

        // telegram: hanya wali A yang punya chat id
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.telegram.org/botTESTTOKEN/sendMessage')
            && $req['chat_id'] === '111'
            && str_contains($req['text'], 'Ani'));
        $this->assertSame(1, AlertLog::where(['channel' => 'telegram', 'status' => 'terkirim'])->count());
        $this->assertSame(2, AlertLog::where(['channel' => 'telegram', 'status' => 'dilewati'])->count());

        $this->assertStringContainsString('terkirim', $run->notifikasi);
    }

    public function test_notifikasi_tidak_dikirim_dua_kali_kecuali_force(): void
    {
        $this->fakeFlask();
        Mail::fake();

        $this->service()->run(self::TGL, null, true);
        $this->service()->run(self::TGL, null, true);
        $this->assertSame(1, $this->bk->notifications()->count());

        $this->service()->run(self::TGL, null, true, true);       // force
        $this->assertSame(2, $this->bk->notifications()->count());
    }

    public function test_flask_error_dicatat_gagal_tanpa_melempar_exception(): void
    {
        Http::fake(['*/predict-batch' => Http::response('Internal error', 500)]);

        $run = $this->service()->run(self::TGL, $this->admin, true);

        $this->assertSame('gagal', $run->status);
        $this->assertNotEmpty($run->pesan);
        $this->assertSame(0, Prediction::count());
        $this->assertSame(0, AlertLog::count());
    }

    public function test_tidak_ada_siswa_tinggi_berarti_tidak_ada_notifikasi(): void
    {
        Http::fake(['*/predict-batch' => Http::response([
            'ok' => true, 'tanggal_ref' => self::TGL, 'model_version' => 'v1', 'peringatan' => [],
            'hasil' => [['student_id' => $this->a[0]->id, 'probabilitas' => 0.02, 'risiko' => 'Rendah', 'fitur' => []]],
        ])]);

        $this->service()->run(self::TGL, null, true);
        $this->assertSame(0, AlertLog::count());
        $this->assertSame(0, $this->bk->notifications()->count());
    }

    public function test_hanya_admin_dan_bk_dapat_menjalankan_prediksi_dari_web(): void
    {
        $this->fakeFlask();
        Mail::fake();

        $this->actingAs($this->waliA)->post('/risiko/jalankan', ['tanggal' => self::TGL])->assertForbidden();
        $this->assertSame(0, Prediction::count());

        $this->actingAs($this->bk)->post('/risiko/jalankan', ['tanggal' => self::TGL, 'notify' => false])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(5, Prediction::count());
    }

    public function test_gagal_dari_web_menampilkan_pesan_error(): void
    {
        Http::fake(['*/predict-batch' => Http::response('x', 500)]);

        $this->actingAs($this->admin)->post('/risiko/jalankan', ['tanggal' => self::TGL])
            ->assertRedirect(route('risiko.index'))
            ->assertSessionHas('error');
    }

    public function test_halaman_risiko_dibatasi_per_peran_dan_filter(): void
    {
        $this->fakeFlask();
        $this->service()->run(self::TGL, null, false);

        $this->actingAs($this->waliA)->get('/risiko')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Risiko/Index')
                ->has('predictions.data', 3)
                ->where('can_run', false)
                ->where('summary.Tinggi', 1));

        $this->actingAs($this->admin)->get('/risiko')
            ->assertInertia(fn (Assert $p) => $p->has('predictions.data', 5)->where('can_run', true));

        $this->actingAs($this->admin)->get('/risiko?risiko=Tinggi')
            ->assertInertia(fn (Assert $p) => $p->has('predictions.data', 2)
                ->where('predictions.data.0.student.nama', 'Ani'));   // probabilitas tertinggi lebih dulu
    }

    public function test_halaman_notifikasi_dan_tandai_dibaca(): void
    {
        $this->fakeFlask();
        Mail::fake();
        $this->service()->run(self::TGL, null, true);

        $this->actingAs($this->bk)->get('/notifikasi')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Notifikasi/Index')->where('unread', 1)->has('notifications.data', 1));

        $this->actingAs($this->bk)->post('/notifikasi/baca')->assertRedirect('/notifikasi');
        $this->assertSame(0, $this->bk->unreadNotifications()->count());
    }

    public function test_dashboard_menampilkan_ringkasan_risiko_dan_notifikasi_belum_dibaca(): void
    {
        $this->fakeFlask();
        Mail::fake();
        $this->service()->run(self::TGL, null, true);

        $this->actingAs($this->bk)->get('/dashboard')
            ->assertInertia(fn (Assert $p) => $p->component('Dashboard')
                ->where('risk.counts.Tinggi', 2)
                ->where('unread', 1));

        $this->actingAs($this->waliA)->get('/dashboard')
            ->assertInertia(fn (Assert $p) => $p->where('risk.counts.Tinggi', 1)->where('risk.counts.Rendah', 1));
    }

    public function test_email_dapat_dirender(): void
    {
        $data = ['tanggal_ref' => self::TGL, 'jumlah' => 1, 'lainnya' => 0,
            'siswa' => [['id' => 1, 'nama' => 'Ani', 'kelas' => 'X TKJ', 'probabilitas' => 71]]];

        $html = (new HighRiskDigestMail($data, 'Guru BK'))->render();

        $this->assertStringContainsString('Ani', $html);
        $this->assertStringContainsString('71%', $html);
    }

    public function test_perintah_ews_predict(): void
    {
        $this->fakeFlask();

        $this->artisan('ews:predict --no-notify')->assertSuccessful();
        $this->assertSame(5, Prediction::count());
    }

    public function test_perintah_ews_predict_gagal_mengembalikan_kode_error(): void
    {
        Http::fake(['*/predict-batch' => Http::response('x', 500)]);

        $this->artisan('ews:predict')->assertFailed();
    }

    public function test_demo_attendance_membuat_data_hari_sekolah_saja(): void
    {
        // 15-21 Juni 2026 = Senin..Minggu -> hanya 5 hari sekolah x 5 siswa
        $this->artisan('ews:demo-attendance 2026-06-15 2026-06-21 --seed=1')->assertSuccessful();

        $this->assertSame(25, Attendance::count());
        $this->assertSame(5, Attendance::distinct('tanggal')->count('tanggal'));

        // tidak menimpa data yang sudah ada tanpa --force
        $this->artisan('ews:demo-attendance 2026-06-15 2026-06-19')->assertFailed();
    }
}
