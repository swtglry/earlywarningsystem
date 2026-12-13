<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\ReadsCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AttendanceSeeder extends Seeder
{
    use ReadsCsv;

    public function run(): void
    {
        DB::disableQueryLog();
        $now = now();
        $buffer = [];
        $total = 0;

        foreach ($this->csvRows('attendances.csv') as $r) {
            $buffer[] = [
                'id' => (int) $r['attendance_id'],
                'student_id' => (int) $r['student_id'],
                'tanggal' => $r['tanggal'],
                'status' => $r['status'],
                'jam_masuk' => $this->nullIfEmpty($r['jam_masuk'] ?? null),
                'keterangan' => null,
                'recorded_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($buffer) >= 1000) {
                DB::table('attendances')->insert($buffer);
                $total += count($buffer);
                $buffer = [];
            }
        }
        if ($buffer) {
            DB::table('attendances')->insert($buffer);
            $total += count($buffer);
        }
        $this->command?->info("{$total} catatan kehadiran dimasukkan.");
    }
}
