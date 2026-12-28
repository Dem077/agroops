<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications', ['notifications' => $request->user()->notifications()->latest()->paginate(25)]);
    }

    public function count(Request $request): JsonResponse
    {
        return response()->json(['unread' => $request->user()->unreadNotifications()->count()])->header('Cache-Control', 'no-store');
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $record = $request->user()->notifications()->where('id', $notification)->firstOrFail();
        $record->markAsRead();
        if (($record->data['kind'] ?? '') === 'message') {
            return redirect()->route('conversations.show', $record->data['conversation_id']);
        }
        if (($record->data['kind'] ?? '') === 'access') {
            return redirect()->route('admin.users');
        }

        return redirect()->route('comments.show', $record->data['comment_id']);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'Notifications marked as read.');
    }
}
