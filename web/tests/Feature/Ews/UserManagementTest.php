<?php

namespace Tests\Feature\Ews;

use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Jalankan:  php artisan test --filter=UserManagementTest
 */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolClass $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kelas = SchoolClass::create(['nama_kelas' => 'X TKJ', 'tingkat' => 'X', 'jurusan' => 'TKJ']);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'name' => 'Rina Wowor',
            'email' => 'rina@sekolah.test',
            'role' => 'wali_kelas',
            'class_id' => $this->kelas->id,
            'telegram_chat_id' => '123456789',
            'is_active' => true,
            'password' => 'RahasiaBaru1',
        ], $over);
    }

    public function test_tamu_dan_non_admin_tidak_boleh_masuk(): void
    {
        $this->get('/pengguna')->assertRedirect('/login');

        foreach (['guru_bk', 'wali_kelas'] as $role) {
            $u = User::factory()->create(['role' => $role, 'class_id' => $this->kelas->id]);
            $this->actingAs($u)->get('/pengguna')->assertForbidden();
            $this->actingAs($u)->post('/pengguna', $this->payload())->assertForbidden();
        }
    }

    public function test_admin_membuat_akun_wali_kelas(): void
    {
        $this->actingAs($this->admin)->post('/pengguna', $this->payload())->assertRedirect('/pengguna');

        $u = User::where('email', 'rina@sekolah.test')->firstOrFail();
        $this->assertSame('wali_kelas', $u->role);
        $this->assertSame($this->kelas->id, (int) $u->class_id);
        $this->assertNotNull($u->email_verified_at);
        $this->assertTrue(Hash::check('RahasiaBaru1', $u->password));
        $this->assertSame(1, (int) $u->is_active);
    }

    public function test_wali_kelas_wajib_punya_kelas_dan_email_harus_unik(): void
    {
        $this->actingAs($this->admin)->post('/pengguna', $this->payload(['class_id' => null]))
            ->assertSessionHasErrors('class_id');

        $this->actingAs($this->admin)->post('/pengguna', $this->payload(['email' => $this->admin->email]))
            ->assertSessionHasErrors('email');

        $this->actingAs($this->admin)->post('/pengguna', $this->payload(['password' => 'pendek']))
            ->assertSessionHasErrors('password');

        $this->actingAs($this->admin)->post('/pengguna', $this->payload(['telegram_chat_id' => 'abc']))
            ->assertSessionHasErrors('telegram_chat_id');
    }

    public function test_peran_selain_wali_menghapus_kelas(): void
    {
        $this->actingAs($this->admin)->post('/pengguna', $this->payload(['role' => 'guru_bk']));

        $this->assertNull(User::where('email', 'rina@sekolah.test')->first()->class_id);
    }

    public function test_ubah_tanpa_sandi_tidak_mengganti_sandi_dan_dengan_sandi_menggantinya(): void
    {
        $u = User::factory()->create(['role' => 'guru_bk']);
        $lama = $u->password;

        $this->actingAs($this->admin)->put("/pengguna/{$u->id}", $this->payload([
            'role' => 'guru_bk', 'class_id' => null, 'email' => $u->email, 'password' => '',
        ]))->assertRedirect('/pengguna');
        $this->assertSame($lama, $u->fresh()->password);

        $this->actingAs($this->admin)->put("/pengguna/{$u->id}", $this->payload([
            'role' => 'guru_bk', 'class_id' => null, 'email' => $u->email, 'password' => 'SandiBaru123',
        ]));
        $this->assertTrue(Hash::check('SandiBaru123', $u->fresh()->password));
    }

    public function test_nonaktifkan_akun_mengeluarkan_pengguna(): void
    {
        $u = User::factory()->create(['role' => 'guru_bk']);

        $this->actingAs($this->admin)->post("/pengguna/{$u->id}/aktif")->assertSessionHas('success');
        $this->assertSame(0, (int) $u->fresh()->is_active);

        auth()->logout();
        $this->actingAs($u->fresh())->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admin_tidak_bisa_menonaktifkan_atau_menurunkan_dirinya_sendiri(): void
    {
        $this->actingAs($this->admin)->post("/pengguna/{$this->admin->id}/aktif")->assertSessionHas('error');
        $this->assertSame(1, (int) ($this->admin->fresh()->is_active ?? 1));

        $this->actingAs($this->admin)->put("/pengguna/{$this->admin->id}", $this->payload([
            'role' => 'guru_bk', 'class_id' => null, 'email' => $this->admin->email,
        ]))->assertSessionHasErrors('role');
        $this->assertSame('admin', $this->admin->fresh()->role);
    }

    public function test_daftar_menandai_akun_yang_masih_bersandi_bawaan(): void
    {
        // pabrik pengguna Breeze memakai sandi "password"
        $this->actingAs($this->admin)->get('/pengguna')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Pengguna/Index')
                ->where('users.total', 1)
                ->where('sandi_bawaan_total', 1));
    }
}
