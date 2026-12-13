<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\ReadsCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HolidaySeeder extends Seeder
{
    use ReadsCsv;

    public function run(): void
    {
        $now = now();
        $rows = [];
        foreach ($this->csvRows('holidays.csv') as $r) {
            $rows[$r['tanggal']] = [
                'tanggal' => $r['tanggal'],
                'keterangan' => $r['keterangan'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('holidays')->insert(array_values($rows));
        $this->command?->info(count($rows) . ' hari libur dimasukkan.');
    }
}
