<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Console\Command;

class DemoAttendance extends Command
{
    protected $signature = 'ews:demo-attendance
        {dari : Tanggal awal YYYY-MM-DD}
        {sampai : Tanggal akhir YYYY-MM-DD}
        {--seed= : Angka seed agar hasil bisa diulang}
        {--force : Timpa data yang sudah ada pada rentang tanggal}';

    protected $description = 'DEMO: buat data kehadiran sintetis untuk rentang tanggal (jangan dipakai untuk evaluasi model)';

    public function handle(): int
    {
        $from = Carbon::parse($this->argument('dari'))->startOfDay();
        $to = Carbon::parse($this->argument('sampai'))->startOfDay();

        if ($to->lt($from) || $from->diffInDays($to) > 31) {
            $this->error('Rentang tanggal tidak valid (maksimal 31 hari).');
            return self::FAILURE;
        }

        $exists = Attendance::whereBetween('tanggal', [$from->toDateString(), $to->toDateString()])->exists();
        if ($exists && ! $this->option('force')) {
            $this->error('Sudah ada data pada rentang itu. Pakai --force untuk menimpa.');
            return self::FAILURE;
        }

        if ($this->option('seed') !== null) {
            mt_srand((int) $this->option('seed'));
        }

        $holidays = Holiday::pluck('tanggal')->flip();
        $ids = Student::orderBy('id')->pluck('id');

        // kecenderungan tiap siswa: jumlah absen 30 hari sebelum tanggal awal
        $abs30 = Attendance::whereBetween('tanggal', [$from->copy()->subDays(30)->toDateString(), $from->copy()->subDay()->toDateString()])
            ->whereIn('status', Attendance::ABSEN)
            ->selectRaw('student_id, count(*) as c')->groupBy('student_id')->pluck('c', 'student_id');

        $lastDate = Attendance::where('tanggal', '<', $from->toDateString())->max('tanggal');
        $prevAbsent = $lastDate
            ? Attendance::where('tanggal', $lastDate)->whereIn('status', Attendance::ABSEN)->pluck('student_id')->flip()->map(fn () => true)->all()
            : [];

        $total = 0;
        $now = now();
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            if ($d->isWeekend() || isset($holidays[$d->toDateString()])) {
                continue;
            }

            $rows = [];
            foreach ($ids as $id) {
                $absentYesterday = $prevAbsent[$id] ?? false;
                $p = $absentYesterday ? 0.55 : min(0.55, 0.015 + 0.035 * ($abs30[$id] ?? 0));
                if ($d->isMonday() || $d->isFriday()) {
                    $p = min(0.6, $p * 1.3);
                }

                $absent = (mt_rand() / mt_getrandmax()) < $p;
                $u = mt_rand() / mt_getrandmax();
                if ($absent) {
                    $status = $u < 0.45 ? 'Sakit' : ($u < 0.70 ? 'Izin' : 'Alpa');
                    $jam = null;
                } else {
                    $late = $u < 0.06;
                    $status = $late ? 'Terlambat' : 'Hadir';
                    $jam = $late ? sprintf('07:%02d:00', mt_rand(5, 55)) : sprintf('06:%02d:00', mt_rand(30, 59));
                }

                $prevAbsent[$id] = $absent;
                $rows[] = [
                    'student_id' => $id, 'tanggal' => $d->toDateString(), 'status' => $status, 'jam_masuk' => $jam,
                    'keterangan' => 'DEMO', 'recorded_by' => null, 'created_at' => $now, 'updated_at' => $now,
                ];
            }

            Attendance::upsert($rows, ['student_id', 'tanggal'], ['status', 'jam_masuk', 'keterangan', 'updated_at']);
            $total += count($rows);
        }

        $this->info("{$total} catatan kehadiran DEMO dibuat ({$from->toDateString()} s/d {$to->toDateString()}).");
        return self::SUCCESS;
    }
}
