<?php

namespace App\Http\Controllers;

use App\Models\AdminInstruction;
use App\Models\User;
use App\Notifications\InstructionUpdated;
use App\Support\BoardSchema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AdminInstructionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate(['body' => 'required|string|max:5000', 'departments' => 'required|array|min:1|max:3', 'departments.*' => ['required', 'distinct', Rule::in(array_keys(BoardSchema::DEPARTMENTS))], 'due_date' => 'nullable|date_format:Y-m-d']);
        DB::transaction(function () use ($request, $data): void {
            $instruction = AdminInstruction::create([...$data, 'user_id' => $request->user()->id, 'completions' => []]);
            foreach (User::whereIn('department', $data['departments'])->where('active', true)->whereNotNull('approved_at')->where('role', '!=', 'pending')->where('id', '!=', $request->user()->id)->get() as $recipient) {
                $recipient->notify(new InstructionUpdated($instruction, $request->user(), $recipient->department));
            }
        });

        return back()->with('status', 'Instruction shared with the selected departments.');
    }

    public function complete(Request $request, AdminInstruction $instruction, string $department): RedirectResponse
    {
        Gate::authorize('edit-department', $department);
        DB::transaction(function () use ($request, $instruction, $department): void {
            $instruction = AdminInstruction::whereKey($instruction->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($department, $instruction->departments, true), 404);
            $completions = $instruction->completions ?? [];
            if (isset($completions[$department])) {
                return;
            }
            $completions[$department] = ['user_id' => $request->user()->id, 'name' => $request->user()->name, 'completed_at' => now()->toIso8601String()];
            $instruction->update(['completions' => $completions]);
            foreach (User::where('role', 'admin')->where('active', true)->whereNotNull('approved_at')->where('id', '!=', $request->user()->id)->get() as $admin) {
                $admin->notify(new InstructionUpdated($instruction, $request->user(), $department, true));
            }
        });

        return back()->with('status', 'Department completion recorded and Admin notified.');
    }
}
