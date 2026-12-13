<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\ReadsCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ClassSeeder extends Seeder
{
    use ReadsCsv;

    public function run(): void
    {
        $now = now();
        $rows = [];
        foreach ($this->csvRows('classes.csv') as $r) {
            $rows[] = [
                'id' => (int) $r['class_id'],
                'nama_kelas' => $r['nama_kelas'],
                'tingkat' => $r['tingkat'],
                'jurusan' => $r['jurusan'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('classes')->insert($rows);
        $this->command?->info(count($rows) . ' kelas dimasukkan.');
    }
}
