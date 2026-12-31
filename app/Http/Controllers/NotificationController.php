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
        $unread = $request->user()->unreadNotifications();

        return response()->json([
            'unread' => (clone $unread)->count(),
            'latest' => (clone $unread)->latest()->limit(5)->get()->map(fn ($notification) => [
                'id' => $notification->id,
                'title' => $notification->data['author'] ?? 'AgroNAT',
                'body' => $notification->data['excerpt'] ?? 'You have a new notification.',
                'created_at' => $notification->created_at->toIso8601String(),
                'url' => route('notifications.index'),
            ]),
        ])->header('Cache-Control', 'private, no-store');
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
        if (($record->data['kind'] ?? '') === 'call') {
            return redirect()->route('calls.history');
        }
        if (($record->data['kind'] ?? '') === 'instruction') {
            return ($record->data['completed'] ?? false)
                ? redirect()->route('admin.dashboard')
                : redirect()->route('board', ['department' => $record->data['department']]);
        }

        return redirect()->route('comments.show', $record->data['comment_id']);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'Notifications marked as read.');
    }
}
