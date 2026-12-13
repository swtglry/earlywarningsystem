<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClassController extends Controller
{
    public function index(): Response
    {
        $wali = User::where('role', 'wali_kelas')->get(['class_id', 'name'])->groupBy('class_id');

        return Inertia::render('Master/Kelas/Index', [
            'classes' => SchoolClass::withCount('students')->orderBy('tingkat')->orderBy('jurusan')->get()->map(fn ($k) => [
                'id' => $k->id,
                'nama_kelas' => $k->nama_kelas,
                'tingkat' => $k->tingkat,
                'jurusan' => $k->jurusan,
                'siswa' => $k->students_count,
                'wali' => ($wali[$k->id] ?? collect())->pluck('name')->values()->all(),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $k = SchoolClass::create($this->validated($request));

        return back()->with('success', "Kelas {$k->nama_kelas} ditambahkan.");
    }

    public function update(Request $request, SchoolClass $kelas): RedirectResponse
    {
        $kelas->update($this->validated($request, $kelas));

        return back()->with('success', "Kelas {$kelas->nama_kelas} diperbarui.");
    }

    public function destroy(SchoolClass $kelas): RedirectResponse
    {
        if ($kelas->students()->exists()) {
            return back()->with('error', "Kelas {$kelas->nama_kelas} masih memiliki siswa. Pindahkan atau hapus siswanya terlebih dahulu.");
        }
        if (User::where('class_id', $kelas->id)->exists()) {
            return back()->with('error', "Kelas {$kelas->nama_kelas} masih terhubung ke akun wali kelas. Ubah kelas akun itu terlebih dahulu.");
        }

        $nama = $kelas->nama_kelas;
        $kelas->delete();

        return back()->with('success', "Kelas {$nama} dihapus.");
    }

    private function validated(Request $request, ?SchoolClass $kelas = null): array
    {
        return $request->validate([
            'nama_kelas' => ['required', 'string', 'max:30', Rule::unique('classes', 'nama_kelas')->ignore($kelas?->id)],
            'tingkat' => ['required', Rule::in(['X', 'XI', 'XII'])],
            'jurusan' => ['required', 'string', 'max:30'],
        ]);
    }
}
