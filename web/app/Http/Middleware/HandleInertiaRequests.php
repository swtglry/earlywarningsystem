<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
            ],
            // dipakai sidebar: peran untuk menu, jumlah notifikasi belum dibaca untuk lencana
            'ews' => fn () => $user ? [
                'role' => $user->role,
                'unread' => $user->unreadNotifications()->count(),
            ] : null,
            // pesan sekali tampil, dibaca oleh layout untuk semua halaman
            'flash' => fn () => $request->session()->get('success'),
            'error' => fn () => $request->session()->get('error'),
        ];
    }
}
