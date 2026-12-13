<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Prediction;
use App\Models\PredictionRun;
use App\Models\SchoolClass;
use App\Services\FeatureImportance;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    private const LEVELS = ['Rendah', 'Sedang', 'Tinggi'];

    public function index(Request $request): Response
    {
        $user = $request->user();

        $classQuery = SchoolClass::query()->orderBy('id');
        if ($user->role === 'wali_kelas') {
            $classQuery->where('id', $user->class_id ?? 0);
        }
        $classes = $classQuery->get(['id', 'nama_kelas']);
        $classIds = $classes->pluck('id')->all();

        // filter kelas untuk grafik tren (hanya kelas yang boleh diakses)
        $kelas = $request->integer('kelas');
        $trendIds = ($kelas && in_array($kelas, $classIds, true)) ? [$kelas] : $classIds;

        // ---- 1. Tren ketidakhadiran per minggu (maks 26 minggu terakhir) ----
        $absenSql = "'" . implode("','", Attendance::ABSEN) . "'";
        $perHari = Attendance::query()
            ->join('students', 'students.id', '=', 'attendances.student_id')
            ->whereIn('students.class_id', $trendIds)
            ->selectRaw("attendances.tanggal as tanggal, count(*) as total, sum(case when attendances.status in ($absenSql) then 1 else 0 end) as absen")
            ->groupBy('attendances.tanggal')
            ->orderBy('attendances.tanggal')
            ->get();

        $minggu = [];
        foreach ($perHari as $r) {
            $key = Carbon::parse($r->tanggal)->startOfWeek()->toDateString();
            $minggu[$key]['total'] = ($minggu[$key]['total'] ?? 0) + (int) $r->total;
            $minggu[$key]['absen'] = ($minggu[$key]['absen'] ?? 0) + (int) $r->absen;
        }
        ksort($minggu);
        $tren = [];
        foreach ($minggu as $awal => $v) {
            $tren[] = ['minggu' => $awal, 'persen_absen' => $v['total'] ? round($v['absen'] / $v['total'] * 100, 1) : 0.0];
        }
        $tren = array_slice($tren, -26);

        // ---- 2. Distribusi risiko per kelas pada tanggal acuan ----
        $dates = Prediction::query()->select('tanggal_ref')->distinct()
            ->orderByDesc('tanggal_ref')->limit(30)->pluck('tanggal_ref')->values();
        $tanggal = $request->query('tanggal');
        if (! $tanggal || ! $dates->contains($tanggal)) {
            $tanggal = $dates->first();
        }

        $perKelas = [];
        foreach ($classes as $c) {
            $perKelas[$c->id] = ['id' => $c->id, 'nama_kelas' => $c->nama_kelas, 'Rendah' => 0, 'Sedang' => 0, 'Tinggi' => 0];
        }
        $totalRisiko = array_fill_keys(self::LEVELS, 0);
        $teratas = [];
        $riwayat = [];

        if ($tanggal) {
            $rows = Prediction::query()
                ->join('students', 'students.id', '=', 'predictions.student_id')
                ->where('predictions.tanggal_ref', $tanggal)
                ->whereIn('students.class_id', $classIds)
                ->selectRaw('students.class_id as class_id, predictions.risiko as risiko, count(*) as total')
                ->groupBy('students.class_id', 'predictions.risiko')
                ->get();
            foreach ($rows as $r) {
                if (isset($perKelas[$r->class_id][$r->risiko])) {
                    $perKelas[$r->class_id][$r->risiko] = (int) $r->total;
                    $totalRisiko[$r->risiko] += (int) $r->total;
                }
            }

            // ---- 3. 10 siswa dengan probabilitas tertinggi ----
            $teratas = Prediction::query()
                ->with('student.schoolClass:id,nama_kelas')
                ->where('tanggal_ref', $tanggal)
                ->whereHas('student', fn ($q) => $q->whereIn('class_id', $classIds))
                ->orderByDesc('probabilitas')->limit(10)->get()
                ->map(fn ($p) => [
                    'student_id' => $p->student_id,
                    'nama' => $p->student?->nama,
                    'kelas' => $p->student?->schoolClass?->nama_kelas,
                    'probabilitas' => $p->probabilitas,
                    'risiko' => $p->risiko,
                ])->values();

            // ---- 4. Riwayat jumlah siswa Tinggi per tanggal acuan (maks 12 terakhir) ----
            $riwayat = Prediction::query()
                ->join('students', 'students.id', '=', 'predictions.student_id')
                ->whereIn('students.class_id', $classIds)
                ->selectRaw("predictions.tanggal_ref as tanggal_ref, sum(case when predictions.risiko = 'Tinggi' then 1 else 0 end) as tinggi, count(*) as total")
                ->groupBy('predictions.tanggal_ref')
                ->orderByDesc('predictions.tanggal_ref')->limit(12)->get()
                ->sortBy('tanggal_ref')->values()
                ->map(fn ($r) => ['tanggal' => $r->tanggal_ref, 'tinggi' => (int) $r->tinggi, 'total' => (int) $r->total]);
        }

        $importance = FeatureImportance::read();

        return Inertia::render('Analitik/Index', [
            'tren' => $tren,
            'per_kelas' => array_values($perKelas),
            'total_risiko' => $totalRisiko,
            'teratas' => $teratas,
            'riwayat' => $riwayat,
            'importance' => $importance,
            'dates' => $dates,
            'tanggal' => $tanggal,
            'classes' => $classes,
            'filters' => ['kelas' => in_array($kelas, $classIds, true) ? $kelas : null],
            'last_run' => PredictionRun::latest('id')->first(),
            'role' => $user->role,
        ]);
    }
}
