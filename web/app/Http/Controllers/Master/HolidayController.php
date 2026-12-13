<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HolidayController extends Controller
{
    public function index(Request $request): Response
    {
        $tahun = $request->integer('tahun');

        $years = Holiday::orderBy('tanggal')->pluck('tanggal')
            ->map(fn ($d) => (int) substr((string) $d, 0, 4))->unique()->values()->all();

        $items = Holiday::query()
            ->when($tahun, fn ($q) => $q->whereYear('tanggal', $tahun))
            ->orderBy('tanggal')
            ->get()
            ->map(fn ($h) => ['id' => $h->id, 'tanggal' => substr((string) $h->tanggal, 0, 10), 'keterangan' => $h->keterangan]);

        return Inertia::render('Master/Libur/Index', [
            'holidays' => $items,
            'years' => $years,
            'tahun' => $tahun ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $h = Holiday::create($this->validated($request));

        return back()->with('success', 'Hari libur ' . substr((string) $h->tanggal, 0, 10) . ' ditambahkan.');
    }

    public function update(Request $request, Holiday $libur): RedirectResponse
    {
        $libur->update($this->validated($request, $libur));

        return back()->with('success', 'Hari libur diperbarui.');
    }

    public function destroy(Holiday $libur): RedirectResponse
    {
        $libur->delete();

        return back()->with('success', 'Hari libur dihapus.');
    }

    private function validated(Request $request, ?Holiday $libur = null): array
    {
        return $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d', Rule::unique('holidays', 'tanggal')->ignore($libur?->id)],
            'keterangan' => ['required', 'string', 'max:100'],
        ]);
    }
}
