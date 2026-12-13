<?php

namespace Database\Seeders;

use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Akun contoh (HANYA untuk pengembangan). Kata sandi semua akun: password
     */
    public function run(): void
    {
        $this->make('Admin Sistem', 'admin@ews.test', 'admin');
        $this->make('Guru BK', 'bk@ews.test', 'guru_bk');

        foreach (SchoolClass::orderBy('id')->get() as $kelas) {
            $this->make(
                'Wali Kelas ' . $kelas->nama_kelas,
                sprintf('wali%02d@ews.test', $kelas->id),
                'wali_kelas',
                $kelas->id
            );
        }
        $this->command?->info('Akun: admin@ews.test, bk@ews.test, wali01..wali12@ews.test (password: password)');
    }

    private function make(string $name, string $email, string $role, ?int $classId = null): void
    {
        $user = new User();
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => 'password',          // di-hash otomatis oleh cast 'hashed' pada model User
            'role' => $role,
            'class_id' => $classId,
            'email_verified_at' => now(),
        ])->save();
    }
}
