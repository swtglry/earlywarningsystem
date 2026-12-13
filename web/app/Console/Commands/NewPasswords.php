<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Ganti kata sandi bawaan seeder menjadi sandi acak. Jalankan SEBELUM mengekspor database ke hosting.
 *   php artisan ews:sandi-baru               -> semua akun
 *   php artisan ews:sandi-baru admin@ews.test -> satu akun
 * Sandi baru hanya ditampilkan sekali di layar; catat dan bagikan ke pemiliknya.
 */
class NewPasswords extends Command
{
    protected $signature = 'ews:sandi-baru {email? : Email akun (kosongkan untuk semua akun)}';

    protected $description = 'Buat kata sandi acak baru untuk satu atau semua akun dan tampilkan sekali';

    public function handle(): int
    {
        $users = User::query()
            ->when($this->argument('email'), fn ($q, $e) => $q->where('email', $e))
            ->orderBy('id')
            ->get();

        if ($users->isEmpty()) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        $rows = [];
        foreach ($users as $u) {
            $sandi = Str::password(12, symbols: false);
            $u->password = $sandi;                 // di-hash oleh cast 'hashed' pada model User
            $u->save();
            $rows[] = [$u->email, $u->role, $sandi];
        }

        $this->table(['Email', 'Peran', 'Kata sandi baru'], $rows);
        $this->warn('Catat sekarang. Kata sandi tidak dapat ditampilkan lagi.');

        return self::SUCCESS;
    }
}
