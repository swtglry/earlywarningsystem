<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\ReadsCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StudentSeeder extends Seeder
{
    use ReadsCsv;

    public function run(): void
    {
        $now = now();
        $buffer = [];
        $total = 0;

        foreach ($this->csvRows('students.csv') as $r) {
            $buffer[] = [
                'id' => (int) $r['student_id'],        // ID dipertahankan agar sama dengan CSV di Colab/Flask
                'nis' => $r['nis'],
                'nama' => $r['nama'],
                'jenis_kelamin' => $r['jenis_kelamin'],
                'class_id' => (int) $r['class_id'],
                'telegram_chat_id' => $this->nullIfEmpty($r['telegram_chat_id'] ?? null),
                'email_wali' => $this->nullIfEmpty($r['email_wali'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($buffer) >= 500) {
                DB::table('students')->insert($buffer);
                $total += count($buffer);
                $buffer = [];
            }
        }
        if ($buffer) {
            DB::table('students')->insert($buffer);
            $total += count($buffer);
        }
        $this->command?->info("{$total} siswa dimasukkan.");
    }
}
