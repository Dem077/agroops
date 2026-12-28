<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\User;
use App\Services\Realtime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConversationController extends Controller
{
    public function index(Request $request): View
    {
        return view('messages.index', $this->sidebar($request));
    }

    private function sidebar(Request $request): array
    {
        return ['conversations' => $this->inboxConversations($request), 'people' => User::whereNotNull('approved_at')->where('active', true)->where('role', '!=', 'pending')->where('id', '!=', $request->user()->id)->orderBy('name')->get()];
    }

    private function inboxConversations(Request $request): LengthAwarePaginator
    {
        Conversation::where('system_key', Conversation::DEPARTMENT_GROUP)->first()?->syncDepartmentParticipants();
        $conversations = $request->user()->conversations()->with(['participants', 'latestMessage'])->orderByDesc('conversations.updated_at')->orderByDesc('conversations.id')->paginate(30);
        foreach ($conversations as $conversation) {
            $conversation->unread_count = $conversation->messages()->where('id', '>', $conversation->pivot->last_read_message_id)->where('user_id', '!=', $request->user()->id)->count();
        }

        return $conversations;
    }

    public function inbox(Request $request): JsonResponse
    {
        $items = $this->inboxConversations($request);

        return response()->json(['conversations' => $items->getCollection()->map(function (Conversation $conversation) use ($request): array {
            $peer = $conversation->participants->firstWhere('id', '!=', $request->user()->id);

            return ['id' => $conversation->id, 'label' => $conversation->labelFor($request->user()), 'type' => $conversation->type, 'url' => route('conversations.show', $conversation), 'preview' => $conversation->latestMessage ? ($conversation->latestMessage->body ?: 'Attachment') : ($conversation->type === 'group' ? $conversation->participants->count().' members' : 'Say hello'), 'time' => $conversation->latestMessage?->created_at->format('H:i'), 'unread' => $conversation->unread_count, 'peer_id' => $conversation->type === 'direct' ? $peer?->id : null, 'avatar' => $conversation->type === 'direct' && $peer?->avatar_path ? route('profile.avatar', $peer) : null];
        })]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(['direct', 'group'])], 'name' => 'required_if:type,group|nullable|string|max:100', 'participants' => 'required|array|min:1|max:50', 'participants.*' => ['required', 'integer', 'distinct', Rule::notIn([$request->user()->id]), Rule::exists('users', 'id')->where(fn ($query) => $query->whereNotNull('approved_at')->where('active', true)->where('role', '!=', 'pending'))]]);
        if ($data['type'] === 'direct' && count($data['participants']) !== 1) {
            throw ValidationException::withMessages(['participants' => 'Select exactly one person for a direct message.']);
        }
        $ids = [$request->user()->id, ...array_map('intval', $data['participants'])];
        sort($ids);
        $conversation = DB::transaction(function () use ($request, $data, $ids) {
            $attributes = ['type' => $data['type'], 'name' => $data['type'] === 'group' ? $data['name'] : null, 'created_by' => $request->user()->id];
            $conversation = $data['type'] === 'direct' ? Conversation::firstOrCreate(['direct_key' => implode(':', $ids)], $attributes) : Conversation::create($attributes);
            $conversation->participants()->syncWithoutDetaching($ids);
            Realtime::users($ids, 'conversation', ['conversation_id' => $conversation->id]);

            return $conversation;
        });

        return redirect()->route('conversations.show', $conversation);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $this->authorizeMember($request, $conversation);
        $conversation->load('participants');
        $messages = $conversation->messages()->with(['author', 'attachments'])->latest('id')->limit(50)->get()->reverse()->values();
        $this->markRead($request, $conversation, $messages->last()?->id ?? 0);

        return view('messages.show', [...compact('conversation', 'messages'), ...$this->sidebar($request)]);
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeMember($request, $conversation);
        $request->validate(['after' => 'nullable|integer|min:0', 'before' => 'nullable|integer|min:1', 'mark_read' => 'nullable|boolean']);
        $query = $conversation->messages()->with(['author', 'attachments']);
        if ($request->filled('before')) {
            $messages = $query->where('id', '<', $request->integer('before'))->latest('id')->limit(50)->get()->reverse()->values();
        } else {
            $messages = $query->where('id', '>', $request->integer('after'))->oldest('id')->limit(50)->get();
        }
        if ($request->boolean('mark_read') && ! $request->filled('before')) {
            $this->markRead($request, $conversation, $messages->last()?->id ?? 0);
        }

        return response()->json(['messages' => $messages->map(fn ($message) => ['id' => $message->id, 'body' => $message->body, 'author' => $message->author->name, 'own' => $message->user_id === $request->user()->id, 'time' => $message->created_at->format('d M H:i'), 'attachments' => $message->attachments->map(fn ($file) => ['name' => $file->original_name, 'url' => route('attachments.show', $file), 'image' => str_starts_with($file->mime_type, 'image/'), 'inline_url' => route('attachments.show', [$file, 'inline' => 1])])])])->header('Cache-Control', 'private, no-store');
    }

    public function authorizeMember(Request $request, Conversation $conversation): void
    {
        $conversation->syncDepartmentParticipants();
        abort_unless($conversation->participants()->where('users.id', $request->user()->id)->exists(), 404);
    }

    private function markRead(Request $request, Conversation $conversation, int $id): void
    {
        if (! $id) {
            return;
        }
        DB::table('conversation_user')->where('conversation_id', $conversation->id)->where('user_id', $request->user()->id)->where('last_read_message_id', '<', $id)->update(['last_read_message_id' => $id, 'updated_at' => now()]);
        foreach ($request->user()->unreadNotifications()->get() as $notification) {
            if (($notification->data['conversation_id'] ?? null) === $conversation->id && ($notification->data['message_id'] ?? 0) <= $id) {
                $notification->markAsRead();
            }
        }
    }
}
