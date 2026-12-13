<?php

namespace App\Http\Controllers;

use App\Models\AlertLog;
use App\Models\SchoolClass;
use App\Services\AlertService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Status pengiriman peringatan dini (in-app, email, Telegram) untuk cross-check.
 *  - admin & guru BK : semua penerima + kesiapan kanal
 *  - wali kelas      : hanya pengiriman untuk dirinya sendiri
 */
class DeliveryController extends Controller
{
    private const CHANNELS = ['database', 'email', 'telegram'];
    private const STATUSES = ['terkirim', 'gagal', 'dilewati'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isWali = $user->role === 'wali_kelas';

        $base = AlertLog::query();
        if ($isWali) {
            $base->where('user_id', $user->id);
        }

        $dates = (clone $base)->select('tanggal_ref')->distinct()->orderByDesc('tanggal_ref')
            ->pluck('tanggal_ref')->map(fn ($d) => substr((string) $d, 0, 10))->values()->all();

        $tanggal = $request->string('tanggal')->toString();
        if (! in_array($tanggal, $dates, true)) {
            $tanggal = $dates[0] ?? null;
        }

        $channel = in_array($request->input('kanal'), self::CHANNELS, true) ? $request->input('kanal') : null;
        $status = in_array($request->input('status'), self::STATUSES, true) ? $request->input('status') : null;

        $scoped = (clone $base)->when($tanggal, fn ($q) => $q->whereDate('tanggal_ref', $tanggal));

        // Ringkasan per kanal x status (pada tanggal terpilih, tanpa filter kanal/status)
        $summary = [];
        foreach (self::CHANNELS as $c) {
            $summary[$c] = array_fill_keys(self::STATUSES, 0);
        }
        (clone $scoped)->selectRaw('channel, status, count(*) as n')->groupBy('channel', 'status')->get()
            ->each(function ($r) use (&$summary) {
                if (isset($summary[$r->channel][$r->status])) {
                    $summary[$r->channel][$r->status] = (int) $r->n;
                }
            });

        $kelasNama = SchoolClass::pluck('nama_kelas', 'id')->all();

        $logs = (clone $scoped)
            ->with('user:id,name,role,class_id')
            ->when($channel, fn ($q) => $q->where('channel', $channel))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($l) => [
                'id' => $l->id,
                'waktu' => $l->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                'penerima' => $l->user?->name ?? '(akun dihapus)',
                'role' => $l->user?->role,
                'kelas' => $l->user?->class_id ? ($kelasNama[$l->user->class_id] ?? null) : null,
                'channel' => $l->channel,
                'status' => $l->status,
                'jumlah_siswa' => $l->jumlah_siswa,
                'pesan' => $l->pesan,
            ]);

        return Inertia::render('Pengiriman/Index', [
            'logs' => $logs,
            'summary' => $summary,
            'dates' => $dates,
            'tanggal' => $tanggal,
            'filters' => ['kanal' => $channel, 'status' => $status],
            'kesiapan' => $isWali ? null : $this->readiness(),
            'role' => $user->role,
            'dapat_diulang' => ($isWali || ! $tanggal) ? 0 : app(AlertService::class)->countRetryable($tanggal),
        ]);
    }

    /** Kirim ulang kanal yang gagal untuk satu tanggal acuan (admin & guru BK). */
    public function retry(Request $request, AlertService $alerts): RedirectResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'guru_bk'], true), 403);

        $tanggal = $request->validate(['tanggal' => ['required', 'date_format:Y-m-d']])['tanggal'];
        $s = $alerts->retryFailed($tanggal);
        $total = array_sum($s);

        if ($total === 0) {
            return back()->with('success', 'Tidak ada pengiriman gagal yang perlu diulang untuk tanggal ini.');
        }

        $pesan = "Kirim ulang selesai: terkirim {$s['terkirim']}, gagal {$s['gagal']}, dilewati {$s['dilewati']}.";

        return $s['gagal'] > 0 ? back()->with('error', $pesan) : back()->with('success', $pesan);
    }

    /** Pesan uji ke akun yang sedang login. */
    public function test(Request $request, AlertService $alerts): RedirectResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'guru_bk'], true), 403);

        $kanal = $request->validate(['kanal' => ['required', 'in:email,telegram']])['kanal'];
        [$ok, $pesan] = $alerts->sendTest($request->user(), $kanal);

        return back()->with($ok ? 'success' : 'error', $pesan);
    }

    /** Kesiapan kanal. Tidak pernah mengirim nilai token/kata sandi ke browser. */
    private function readiness(): array
    {
        $mailer = (string) config('mail.default');

        $tanpaChat = User::query()
            ->whereIn('role', ['guru_bk', 'wali_kelas'])
            ->where(fn ($q) => $q->whereNull('telegram_chat_id')->orWhere('telegram_chat_id', ''))
            ->orderBy('name')
            ->get(['id', 'name', 'role'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role])
            ->values()->all();

        return [
            'mailer' => $mailer,
            'email_nyata' => ! in_array($mailer, ['log', 'array'], true),
            'telegram_token' => filled(config('ews.telegram_token')),
            'penerima_total' => User::whereIn('role', ['guru_bk', 'wali_kelas'])->count(),
            'tanpa_chat_id' => $tanpaChat,
        ];
    }
}
