<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Kelola data siswa (admin & guru BK): tambah, ubah, hapus, impor CSV. */
class StudentManageController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $kelas = $request->integer('kelas');

        $students = Student::query()
            ->with('schoolClass:id,nama_kelas')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nama', 'like', "%{$q}%")->orWhere('nis', 'like', "%{$q}%")))
            ->when($kelas, fn ($w) => $w->where('class_id', $kelas))
            ->orderBy('class_id')->orderBy('nama')
            ->paginate(20)
            ->withQueryString()
            ->through(fn ($s) => [
                'id' => $s->id,
                'nis' => $s->nis,
                'nama' => $s->nama,
                'jenis_kelamin' => $s->jenis_kelamin,
                'kelas' => $s->schoolClass?->nama_kelas,
            ]);

        return Inertia::render('Master/Siswa/Index', [
            'students' => $students,
            'classes' => SchoolClass::orderBy('id')->get(['id', 'nama_kelas']),
            'filters' => ['q' => $q, 'kelas' => $kelas ?: null],
            'import_errors' => session('import_errors'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Master/Siswa/Form', ['student' => null, 'classes' => $this->classes()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $s = Student::create($this->validated($request));

        return redirect()->route('master.siswa.index')->with('success', "Siswa {$s->nama} ditambahkan. Prediksi baru tersedia setelah siswa memiliki minimal 20 hari sekolah riwayat absensi.");
    }

    public function edit(Student $siswa): Response
    {
        return Inertia::render('Master/Siswa/Form', [
            'student' => $siswa->only(['id', 'nis', 'nama', 'jenis_kelamin', 'class_id']),
            'classes' => $this->classes(),
        ]);
    }

    public function update(Request $request, Student $siswa): RedirectResponse
    {
        $siswa->update($this->validated($request, $siswa));

        return redirect()->route('master.siswa.index')->with('success', "Data {$siswa->nama} diperbarui.");
    }

    public function destroy(Student $siswa): RedirectResponse
    {
        if ($siswa->attendances()->exists()) {
            return back()->with('error', "{$siswa->nama} sudah memiliki catatan absensi dan tidak dapat dihapus agar riwayat tidak hilang. Ubah kelasnya bila siswa pindah.");
        }

        $nama = $siswa->nama;
        $siswa->delete();

        return back()->with('success', "Siswa {$nama} dihapus.");
    }

    /** Impor CSV: kolom nis, nama, jenis_kelamin (L/P), kelas (nama kelas). Semua baris divalidasi dulu; salah satu gagal = tidak ada yang tersimpan. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $first = fgets($handle);
        if ($first === false) {
            fclose($handle);

            return back()->with('import_errors', ['File kosong.']);
        }
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);          // buang BOM
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn ($h) => strtolower(trim($h)), str_getcsv(trim($first), $delim));

        if (count($header) !== count(array_unique($header))) {
            fclose($handle);

            return back()->with('import_errors', ['Header memiliki nama kolom ganda.']);
        }

        foreach (['nis', 'nama', 'jenis_kelamin', 'kelas'] as $wajib) {
            if (! in_array($wajib, $header, true)) {
                fclose($handle);

                return back()->with('import_errors', ["Kolom \"{$wajib}\" tidak ditemukan. Gunakan header: nis, nama, jenis_kelamin, kelas."]);
            }
        }

        $kelasMap = SchoolClass::pluck('id', 'nama_kelas')->all();
        $rows = [];
        $errors = [];
        $seen = [];
        $line = 1;

        while (($raw = fgetcsv($handle, 0, $delim)) !== false) {
            $line++;
            if ($raw === [null] || count(array_filter($raw, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $r = array_combine($header, array_pad(array_slice(array_map('trim', $raw), 0, count($header)), count($header), ''));
            $nis = (string) $r['nis'];
            $jk = strtoupper($r['jenis_kelamin']);

            if ($nis === '' || strlen($nis) > 20) {
                $errors[] = "Baris {$line}: NIS kosong atau lebih dari 20 karakter.";
            } elseif (isset($seen[$nis])) {
                $errors[] = "Baris {$line}: NIS {$nis} dobel dengan baris {$seen[$nis]}.";
            }
            if ($r['nama'] === '' || mb_strlen($r['nama']) > 100) {
                $errors[] = "Baris {$line}: nama kosong atau lebih dari 100 karakter.";
            }
            if (! in_array($jk, ['L', 'P'], true)) {
                $errors[] = "Baris {$line}: jenis_kelamin harus L atau P.";
            }
            if (! isset($kelasMap[$r['kelas']])) {
                $errors[] = "Baris {$line}: kelas \"{$r['kelas']}\" tidak ada. Tambahkan dulu di Master Data > Kelas.";
            }

            $seen[$nis] = $line;
            $rows[] = ['nis' => $nis, 'nama' => $r['nama'], 'jenis_kelamin' => $jk, 'class_id' => $kelasMap[$r['kelas']] ?? null];

            if (count($errors) >= 20) {
                $errors[] = 'Terlalu banyak kesalahan, pemeriksaan dihentikan.';
                break;
            }
        }
        fclose($handle);

        if ($errors) {
            return back()->with('import_errors', $errors);
        }
        if (! $rows) {
            return back()->with('import_errors', ['Tidak ada baris data.']);
        }
        if (count($rows) > 2000) {
            return back()->with('import_errors', ['Maksimal 2000 baris per impor.']);
        }

        $baru = 0;
        $diperbarui = 0;
        DB::transaction(function () use ($rows, &$baru, &$diperbarui) {
            foreach ($rows as $r) {
                $s = Student::firstOrNew(['nis' => $r['nis']]);
                $s->exists ? $diperbarui++ : $baru++;
                $s->fill(['nama' => $r['nama'], 'jenis_kelamin' => $r['jenis_kelamin'], 'class_id' => $r['class_id']])->save();
            }
        });

        return back()->with('success', "Impor selesai: {$baru} siswa baru, {$diperbarui} diperbarui.");
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "nis,nama,jenis_kelamin,kelas\n";
            echo "20260001,Contoh Siswa Satu,L,X TKJ\n";
            echo "20260002,Contoh Siswa Dua,P,X RPL\n";
        }, 'template_siswa.csv', ['Content-Type' => 'text/csv']);
    }

    private function classes(): array
    {
        return SchoolClass::orderBy('id')->get(['id', 'nama_kelas'])->all();
    }

    private function validated(Request $request, ?Student $siswa = null): array
    {
        return $request->validate([
            'nis' => ['required', 'string', 'max:20', Rule::unique('students', 'nis')->ignore($siswa?->id)],
            'nama' => ['required', 'string', 'max:100'],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'class_id' => ['required', 'integer', 'exists:classes,id'],
        ]);
    }
}
