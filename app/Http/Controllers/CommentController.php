<?php

namespace App\Http\Controllers;

use App\Models\DepartmentComment;
use App\Models\User;
use App\Notifications\DepartmentCommented;
use App\Support\BoardSchema;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    public function index(Request $request, string $department): View
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $date = $request->query('date') ?: today()->format('Y-m-d');

        return view('discussion', ['department' => $department, 'date' => $date, 'title' => BoardSchema::departments()[$department], 'comments' => DepartmentComment::with('author')->where('department', $department)->whereDate('board_date', $date)->latest()->paginate(20)->withQueryString()]);
    }

    public function show(DepartmentComment $comment): View
    {
        return view('comment', ['comment' => $comment->load('author'), 'title' => BoardSchema::departments()[$comment->department]]);
    }

    public function store(Request $request, string $department): RedirectResponse
    {
        Gate::authorize('comment-department');
        $data = $request->validate(['body' => 'required|string|max:4000', 'board_date' => 'required|date_format:Y-m-d', 'client_token' => 'required|uuid']);
        $comment = DB::transaction(function () use ($request, $data, $department) {
            $comment = DepartmentComment::firstOrCreate(['user_id' => $request->user()->id, 'client_token' => $data['client_token']], ['department' => $department, 'board_date' => $data['board_date'], 'body' => $data['body']]);
            if ($comment->wasRecentlyCreated) {
                $recipients = User::where('id', '!=', $request->user()->id)->where(fn ($query) => $query->where('role', 'admin')->orWhere(fn ($query) => $query->where('role', 'hod')->where('department', $department)))->get();
                foreach ($recipients as $recipient) {
                    $recipient->notify(new DepartmentCommented($comment));
                }
            }

            return $comment;
        });

        return redirect()->route('comments.show', $comment)->with('status', 'Comment posted. The department HOD and Admin have been notified.');
    }
}
