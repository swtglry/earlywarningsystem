<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Prediction;
use App\Models\PredictionRun;
use App\Models\SchoolClass;
use App\Services\RiskPredictionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class RiskController extends Controller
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

        $dates = Prediction::query()->select('tanggal_ref')->distinct()
            ->orderByDesc('tanggal_ref')->limit(30)->pluck('tanggal_ref')->values();
        $tanggal = $request->query('tanggal') ?: $dates->first();

        $base = Prediction::query()
            ->where('tanggal_ref', $tanggal)
            ->whereHas('student', fn ($q) => $q->whereIn('class_id', $classes->pluck('id')));

        $summary = array_fill_keys(self::LEVELS, 0);
        $rows = (clone $base)->select('risiko', DB::raw('count(*) as total'))->groupBy('risiko')->pluck('total', 'risiko');
        foreach ($rows as $level => $total) {
            $summary[$level] = (int) $total;
        }

        $query = (clone $base)->with('student.schoolClass');
        $risiko = $request->query('risiko');
        if (in_array($risiko, self::LEVELS, true)) {
            $query->where('risiko', $risiko);
        }
        if ($kelas = $request->integer('kelas')) {
            $query->whereHas('student', fn ($q) => $q->where('class_id', $kelas));
        }
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $query->whereHas('student', fn ($s) => $s->where('nama', 'like', "%{$q}%"));
        }

        return Inertia::render('Risiko/Index', [
            'predictions' => $query->orderByDesc('probabilitas')->paginate(25)->withQueryString(),
            'summary' => $summary,
            'dates' => $dates,
            'tanggal' => $tanggal,
            'classes' => $classes,
            'filters' => ['risiko' => $risiko, 'kelas' => $kelas ?: null, 'q' => $q],
            'last_run' => PredictionRun::latest('id')->first(),
            'can_run' => in_array($user->role, ['admin', 'guru_bk'], true),
            'default_date' => Attendance::max('tanggal'),
            'flash' => session('success'),
            'error' => session('error'),
        ]);
    }

    public function run(Request $request, RiskPredictionService $service): RedirectResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'guru_bk'], true), 403, 'Hanya admin / guru BK.');

        $data = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'notify' => ['nullable', 'boolean'],
        ]);

        $run = $service->run($data['tanggal'] ?? null, $request->user(), (bool) ($data['notify'] ?? true));

        if ($run->status !== 'selesai') {
            return redirect()->route('risiko.index')->with('error', 'Prediksi gagal: ' . $run->pesan);
        }

        return redirect()
            ->route('risiko.index', ['tanggal' => $run->tanggal_ref])
            ->with('success', "Prediksi {$run->jumlah_siswa} siswa selesai (Tinggi: {$run->tinggi}, Sedang: {$run->sedang}, Rendah: {$run->rendah})."
                . ($run->notifikasi ? " Notifikasi: {$run->notifikasi}." : ''));
    }
}
