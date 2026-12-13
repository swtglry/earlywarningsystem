<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $items = $request->user()->notifications()->paginate(10)->through(fn ($n) => [
            'id' => $n->id,
            'data' => $n->data,
            'read' => $n->read_at !== null,
            'created_at' => $n->created_at->timezone(config('app.timezone'))->format('Y-m-d H:i'),
        ]);

        return Inertia::render('Notifikasi/Index', [
            'notifications' => $items,
            'unread' => $request->user()->unreadNotifications()->count(),
            'flash' => session('success'),
        ]);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return redirect()->route('notifikasi.index')->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
