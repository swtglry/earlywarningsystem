<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Prediction;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\FeatureImportance;
use App\Services\RiskExplainer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $kelas = $request->integer('kelas');

        $classQuery = SchoolClass::query()->orderBy('id');
        if ($user->role === 'wali_kelas') {
            $classQuery->where('id', $user->class_id ?? 0);
        }
        $classes = $classQuery->get(['id', 'nama_kelas']);

        $latest = Attendance::max('tanggal');
        $cut = $latest ? Carbon::parse($latest)->subDays(30)->toDateString() : null;

        $query = Student::query()
            ->with('schoolClass:id,nama_kelas')
            ->withCount(['attendances as absen_30h' => function ($a) use ($cut) {
                $a->whereIn('status', Attendance::ABSEN);
                if ($cut) {
                    $a->where('tanggal', '>', $cut);
                }
            }])
            ->whereIn('class_id', $classes->pluck('id'));

        if ($kelas) {
            $query->where('class_id', $kelas);
        }
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('nama', 'like', "%{$q}%")->orWhere('nis', 'like', "%{$q}%");
            });
        }

        return Inertia::render('Siswa/Index', [
            'students' => $query->orderBy('nama')->paginate(25)->withQueryString(),
            'classes' => $classes,
            'filters' => ['q' => $q, 'kelas' => $kelas ?: null],
            'latest_date' => $latest,
        ]);
    }

    /** Detail satu siswa: riwayat kehadiran, riwayat risiko, dan penjelasan faktor. */
    public function show(Request $request, Student $student): Response
    {
        $user = $request->user();
        if ($user->role === 'wali_kelas') {
            abort_unless((int) $user->class_id === (int) $student->class_id, 403, 'Bukan siswa kelas Anda.');
        }
        $student->load('schoolClass:id,nama_kelas');

        // 60 hari kalender terakhir dari catatan terakhir siswa
        $last = Attendance::where('student_id', $student->id)->max('tanggal');
        $kehadiran = collect();
        $ringkas = array_fill_keys(Attendance::STATUSES, 0);
        if ($last) {
            $from = Carbon::parse($last)->subDays(60)->toDateString();
            $kehadiran = Attendance::where('student_id', $student->id)
                ->where('tanggal', '>', $from)->orderBy('tanggal')
                ->get(['tanggal', 'status'])
                ->map(fn ($a) => ['tanggal' => $a->tanggal instanceof Carbon ? $a->tanggal->toDateString() : (string) $a->tanggal, 'status' => $a->status]);
            $cut30 = Carbon::parse($last)->subDays(30)->toDateString();
            foreach ($kehadiran->where('tanggal', '>', $cut30) as $k) {
                $ringkas[$k['status']]++;
            }
        }

        $riwayat = Prediction::where('student_id', $student->id)
            ->orderByDesc('tanggal_ref')->limit(12)->get(['tanggal_ref', 'probabilitas', 'risiko'])
            ->sortBy('tanggal_ref')->values()
            ->map(fn ($p) => ['tanggal' => (string) $p->tanggal_ref, 'probabilitas' => $p->probabilitas, 'risiko' => $p->risiko]);

        $terbaru = Prediction::where('student_id', $student->id)->orderByDesc('tanggal_ref')->first();
        $penjelasan = [];
        $fitur = null;
        if ($terbaru) {
            $fitur = $terbaru->fitur;
            $populasi = Prediction::where('tanggal_ref', $terbaru->tanggal_ref)
                ->pluck('fitur')->filter()->map(fn ($f) => is_array($f) ? $f : json_decode($f, true))->filter()->values()->all();
            $bobot = FeatureImportance::weights(FeatureImportance::read());
            $penjelasan = RiskExplainer::explain((array) $fitur, $populasi, $bobot);
        }

        return Inertia::render('Siswa/Show', [
            'student' => [
                'id' => $student->id,
                'nis' => $student->nis,
                'nama' => $student->nama,
                'jenis_kelamin' => $student->jenis_kelamin,
                'kelas' => $student->schoolClass?->nama_kelas,
            ],
            'kehadiran' => $kehadiran->values(),
            'ringkas' => $ringkas,
            'riwayat' => $riwayat,
            'terbaru' => $terbaru ? [
                'tanggal' => (string) $terbaru->tanggal_ref,
                'probabilitas' => $terbaru->probabilitas,
                'risiko' => $terbaru->risiko,
                'model_version' => $terbaru->model_version,
            ] : null,
            'penjelasan' => $penjelasan,
            'fitur' => $fitur ? collect(RiskExplainer::LABELS)->map(fn ($label, $k) => [
                'fitur' => $k, 'label' => $label, 'nilai' => isset($fitur[$k]) ? round((float) $fitur[$k], 3) : null,
            ])->values() : [],
        ]);
    }
}
