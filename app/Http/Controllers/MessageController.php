<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Notifications\ConversationMessaged;
use App\Services\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MessageController extends Controller
{
    public function store(Request $request, Conversation $conversation, ConversationController $access): JsonResponse|RedirectResponse
    {
        $access->authorizeMember($request, $conversation);
        $data = $request->validate(['body' => 'nullable|string|max:8000|required_without:attachments', 'client_token' => 'required|uuid', 'attachments' => 'nullable|array|max:5', 'attachments.*' => 'required|file|max:10240|mimes:jpg,jpeg,png,webp,gif,pdf,txt,csv,doc,docx,xls,xlsx,ppt,pptx,zip']);
        $paths = [];
        try {
            $message = DB::transaction(function () use ($request, $conversation, $data, &$paths) {
                $existing = $request->user()->id;
                $message = Message::firstOrCreate(['user_id' => $existing, 'client_token' => $data['client_token']], ['conversation_id' => $conversation->id, 'body' => $data['body'] ?? null]);
                abort_unless($message->conversation_id === $conversation->id, 409);
                if (! $message->wasRecentlyCreated) {
                    return $message;
                }
                foreach ($request->file('attachments', []) as $file) {
                    $path = $file->store('chat-attachments', 'local');
                    $paths[] = $path;
                    $name = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', basename($file->getClientOriginalName())), 0, 255);
                    $message->attachments()->create(['path' => $path, 'original_name' => $name ?: 'Attachment', 'mime_type' => $file->getMimeType() ?: 'application/octet-stream', 'size' => $file->getSize()]);
                }
                $conversation->touch();
                $ids = $conversation->participants()->where('active', true)->whereNotNull('approved_at')->pluck('users.id')->all();
                Realtime::users($ids, 'message', ['conversation_id' => $conversation->id, 'message_id' => $message->id]);
                foreach ($conversation->participants()->where('users.id', '!=', $request->user()->id)->where('active', true)->whereNotNull('approved_at')->get() as $recipient) {
                    $recipient->notify(new ConversationMessaged($message));
                }

                return $message;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }
        if ($request->expectsJson()) {
            return response()->json(['id' => $message->id, 'token' => (string) Str::uuid()]);
        }

        return redirect()->route('conversations.show', $conversation);
    }

    public function attachment(Request $request, MessageAttachment $attachment, ConversationController $access): BinaryFileResponse
    {
        $access->authorizeMember($request, $attachment->message->conversation);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);
        $headers = ['Content-Type' => $attachment->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];
        if ($request->boolean('inline') && in_array($attachment->mime_type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            return response()->file(Storage::disk('local')->path($attachment->path), $headers);
        }

        return response()->download(Storage::disk('local')->path($attachment->path), $attachment->original_name, $headers);
    }
}
