<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $classes = $this->allowedClasses($request);
        $kelasId = (int) $request->query('kelas', $classes->first()->id ?? 0);

        if ($classes->isNotEmpty()) {
            abort_unless($classes->contains('id', $kelasId), 403, 'Anda tidak berhak mengakses kelas ini.');
        }

        $tanggal = $this->resolveDate($request->query('tanggal'));
        $warning = $this->dateProblem($tanggal);

        $students = collect();
        if ($classes->isNotEmpty()) {
            $list = Student::where('class_id', $kelasId)->orderBy('nama')->get(['id', 'nis', 'nama']);
            $existing = Attendance::where('tanggal', $tanggal)
                ->whereIn('student_id', $list->pluck('id'))
                ->get()->keyBy('student_id');

            $students = $list->map(function ($s) use ($existing) {
                $a = $existing->get($s->id);
                return [
                    'id' => $s->id,
                    'nis' => $s->nis,
                    'nama' => $s->nama,
                    'status' => $a->status ?? 'Hadir',
                    'jam_masuk' => $a && $a->jam_masuk ? substr($a->jam_masuk, 0, 5) : '',
                    'keterangan' => $a->keterangan ?? '',
                    'tercatat' => (bool) $a,
                ];
            })->values();
        }

        return Inertia::render('Absensi/Index', [
            'classes' => $classes,
            'kelas' => $kelasId,
            'tanggal' => $tanggal,
            'students' => $students,
            'statuses' => Attendance::STATUSES,
            'warning' => $warning,
            'flash' => session('success'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kelas' => ['required', 'integer', 'exists:classes,id'],
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'records.*.status' => ['required', Rule::in(Attendance::STATUSES)],
            'records.*.jam_masuk' => ['nullable', 'date_format:H:i'],
            'records.*.keterangan' => ['nullable', 'string', 'max:100'],
        ]);

        $classes = $this->allowedClasses($request);
        abort_unless($classes->contains('id', (int) $data['kelas']), 403, 'Anda tidak berhak mengisi kelas ini.');

        if ($problem = $this->dateProblem($data['tanggal'])) {
            throw ValidationException::withMessages(['tanggal' => $problem]);
        }

        $validIds = Student::where('class_id', $data['kelas'])->pluck('id')->all();
        foreach ($data['records'] as $r) {
            if (! in_array((int) $r['student_id'], $validIds, true)) {
                throw ValidationException::withMessages(['records' => 'Ada siswa yang bukan anggota kelas terpilih.']);
            }
        }

        $now = now();
        $rows = [];
        foreach ($data['records'] as $r) {
            $hadir = in_array($r['status'], ['Hadir', 'Terlambat'], true);
            $rows[] = [
                'student_id' => (int) $r['student_id'],
                'tanggal' => $data['tanggal'],
                'status' => $r['status'],
                'jam_masuk' => $hadir && ! empty($r['jam_masuk']) ? $r['jam_masuk'] : null,
                'keterangan' => ! empty($r['keterangan']) ? trim($r['keterangan']) : null,
                'recorded_by' => $request->user()->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        Attendance::upsert(
            $rows,
            ['student_id', 'tanggal'],
            ['status', 'jam_masuk', 'keterangan', 'recorded_by', 'updated_at']
        );

        return redirect()
            ->route('absensi.index', ['kelas' => $data['kelas'], 'tanggal' => $data['tanggal']])
            ->with('success', count($rows) . ' catatan kehadiran tanggal ' . $data['tanggal'] . ' berhasil disimpan.');
    }

    /** Kelas yang boleh diakses: wali kelas = kelasnya sendiri; admin & guru BK = semua. */
    private function allowedClasses(Request $request): Collection
    {
        $user = $request->user();
        $q = SchoolClass::query()->orderBy('id');
        if ($user->role === 'wali_kelas') {
            $q->where('id', $user->class_id ?? 0);
        }
        return $q->get(['id', 'nama_kelas']);
    }

    /** Tanggal default = hari sekolah setelah catatan terakhir (atau catatan terakhir bila sudah lewat hari ini). */
    private function resolveDate(?string $input): string
    {
        if ($input) {
            try {
                return Carbon::createFromFormat('Y-m-d', $input)->toDateString();
            } catch (\Throwable $e) {
                // jatuh ke default
            }
        }

        $last = Attendance::max('tanggal');
        if (! $last) {
            return today()->toDateString();
        }

        $next = Carbon::parse($last)->addDay();
        while ($next->isWeekend() || Holiday::where('tanggal', $next->toDateString())->exists()) {
            $next->addDay();
        }

        return $next->greaterThan(today()) ? Carbon::parse($last)->toDateString() : $next->toDateString();
    }

    private function dateProblem(string $tanggal): ?string
    {
        $d = Carbon::parse($tanggal);
        if ($d->isWeekend()) {
            return 'Tanggal ini hari Sabtu/Minggu, bukan hari sekolah.';
        }
        if ($h = Holiday::where('tanggal', $d->toDateString())->first()) {
            return 'Tanggal ini hari libur: ' . $h->keterangan . '.';
        }
        return null;
    }
}
