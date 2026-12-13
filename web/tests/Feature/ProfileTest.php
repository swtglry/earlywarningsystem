<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Menggantikan ProfileTest bawaan Breeze: email tidak diubah sendiri oleh pengguna
 * dan penghapusan akun mandiri dimatikan (akun dikelola admin).
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_profil_dapat_dibuka(): void
    {
        $user = User::factory()->create(['role' => 'wali_kelas']);

        $this->actingAs($user)->get('/profile')->assertOk();
    }

    public function test_nama_dapat_diubah_tetapi_email_tidak(): void
    {
        $user = User::factory()->create(['role' => 'wali_kelas', 'email' => 'asli@sekolah.test']);

        $this->actingAs($user)->patch('/profile', ['name' => 'Nama Baru', 'email' => 'lain@sekolah.test'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame('asli@sekolah.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_kata_sandi_dapat_diganti(): void
    {
        $user = User::factory()->create(['role' => 'guru_bk']);

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'password',
            'password' => 'SandiBaru123',
            'password_confirmation' => 'SandiBaru123',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('SandiBaru123', $user->fresh()->password));
    }

    public function test_ganti_sandi_ditolak_bila_sandi_lama_salah_atau_konfirmasi_beda(): void
    {
        $user = User::factory()->create(['role' => 'guru_bk']);

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'salah', 'password' => 'SandiBaru123', 'password_confirmation' => 'SandiBaru123',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'password', 'password' => 'SandiBaru123', 'password_confirmation' => 'beda',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_hapus_akun_mandiri_dimatikan(): void
    {
        $user = User::factory()->create(['role' => 'wali_kelas']);

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertStatus(405);
        $this->assertNotNull(User::find($user->id));
    }
}
