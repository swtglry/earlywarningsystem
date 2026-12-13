<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Models\User;
use App\Services\AlertService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Kelola pengguna - khusus admin (route dibatasi EnsureRole:admin). */
class UserController extends Controller
{
    private const ROLES = ['admin', 'guru_bk', 'wali_kelas'];

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $role = in_array($request->query('role'), self::ROLES, true) ? $request->query('role') : null;

        $users = User::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->when($role, fn ($w) => $w->where('role', $role))
            ->orderByRaw("case role when 'admin' then 0 when 'guru_bk' then 1 else 2 end")
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $kelas = SchoolClass::pluck('nama_kelas', 'id')->all();

        // Penanda akun yang masih memakai kata sandi bawaan seeder ("password").
        $bawaan = User::select('id', 'password')->get()
            ->filter(fn ($u) => Hash::check('password', $u->password))
            ->pluck('id')->all();

        return Inertia::render('Pengguna/Index', [
            'users' => $users->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'kelas' => $u->class_id ? ($kelas[$u->class_id] ?? null) : null,
                'is_active' => (int) ($u->is_active ?? 1) === 1,
                'telegram' => filled($u->telegram_chat_id),
                'sandi_bawaan' => in_array($u->id, $bawaan, true),
            ]),
            'filters' => ['q' => $q, 'role' => $role],
            'sandi_bawaan_total' => count($bawaan),
            'me' => $request->user()->id,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Pengguna/Form', ['user' => null, 'classes' => $this->classes()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $user = new User();
        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],               // di-hash oleh cast 'hashed' pada model User
            'role' => $data['role'],
            'class_id' => $data['role'] === 'wali_kelas' ? $data['class_id'] : null,
            'telegram_chat_id' => $data['telegram_chat_id'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'email_verified_at' => now(),                   // dibuat admin, tidak perlu verifikasi email
        ])->save();

        return redirect()->route('pengguna.index')->with('success', "Akun {$user->name} dibuat.");
    }

    public function edit(User $user): Response
    {
        return Inertia::render('Pengguna/Form', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'class_id' => $user->class_id,
                'telegram_chat_id' => $user->telegram_chat_id,
                'is_active' => (int) ($user->is_active ?? 1) === 1,
            ],
            'classes' => $this->classes(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $self = $user->id === $request->user()->id;

        if ($self && ($data['role'] !== 'admin' || ! ($data['is_active'] ?? true))) {
            return back()->withErrors(['role' => 'Anda tidak dapat menurunkan peran atau menonaktifkan akun Anda sendiri.']);
        }
        if ($user->role === 'admin' && ($data['role'] !== 'admin' || ! ($data['is_active'] ?? true)) && $this->activeAdmins($user) === 0) {
            return back()->withErrors(['role' => 'Minimal harus ada satu admin aktif.']);
        }

        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'class_id' => $data['role'] === 'wali_kelas' ? $data['class_id'] : null,
            'telegram_chat_id' => $data['telegram_chat_id'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
        if (! empty($data['password'])) {
            $user->forceFill(['password' => $data['password']]);
        }
        $user->save();

        return redirect()->route('pengguna.index')->with('success', "Akun {$user->name} diperbarui.");
    }

    /** Aktifkan atau nonaktifkan akun dengan satu klik. */
    public function toggle(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $aktif = (int) ($user->is_active ?? 1) === 1;
        if ($aktif && $user->role === 'admin' && $this->activeAdmins($user) === 0) {
            return back()->with('error', 'Minimal harus ada satu admin aktif.');
        }

        $user->forceFill(['is_active' => ! $aktif])->save();

        return back()->with('success', $user->name . ($aktif ? ' dinonaktifkan.' : ' diaktifkan kembali.'));
    }

    /** Kirim pesan Telegram uji ke pengguna yang dipilih. */
    public function testTelegram(User $user, AlertService $alerts): RedirectResponse
    {
        [$ok, $pesan] = $alerts->sendTest($user, 'telegram');

        return back()->with($ok ? 'success' : 'error', $user->name . ': ' . $pesan);
    }

    private function classes(): array
    {
        return SchoolClass::orderBy('id')->get(['id', 'nama_kelas'])->all();
    }

    /** Jumlah admin aktif LAIN selain $except. */
    private function activeAdmins(User $except): int
    {
        return User::where('role', 'admin')->where('is_active', true)->where('id', '!=', $except->id)->count();
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(self::ROLES)],
            'class_id' => [Rule::requiredIf($request->input('role') === 'wali_kelas'), 'nullable', 'integer', 'exists:classes,id'],
            'telegram_chat_id' => ['nullable', 'regex:/^-?\d{5,20}$/'],
            'is_active' => ['boolean'],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::min(8)],
        ], [
            'telegram_chat_id.regex' => 'Chat ID Telegram berupa angka (boleh diawali tanda minus).',
        ]);
    }
}
