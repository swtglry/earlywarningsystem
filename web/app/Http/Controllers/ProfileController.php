<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Profil pengguna. Email, peran, dan kelas hanya dapat diubah admin (menu Pengguna),
 * sehingga pengguna tidak bisa mengunci diri sendiri dari akun.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $u = $request->user();

        return Inertia::render('Profile/Edit', [
            'profil' => ['name' => $u->name, 'email' => $u->email, 'role' => $u->role],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $request->user()->update($data);

        return back()->with('success', 'Nama diperbarui.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::min(8), 'confirmed'],
        ]);

        $request->user()->update(['password' => $data['password']]);   // di-hash oleh cast pada model User

        return back()->with('success', 'Kata sandi diperbarui.');
    }
}
