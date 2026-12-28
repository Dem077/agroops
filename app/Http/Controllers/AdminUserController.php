<?php

namespace App\Http\Controllers;

use App\Models\StaffMember;
use App\Models\User;
use App\Support\BoardSchema;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->role === 'admin', 403);

        return view('admin-users', ['users' => User::orderByRaw("CASE WHEN role = 'pending' THEN 0 ELSE 1 END")->orderBy('name')->paginate(30)]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate(['role' => ['required', Rule::in(['admin', 'hod', 'staff', 'pending'])], 'department' => ['nullable', Rule::requiredIf(in_array($request->input('role'), ['hod', 'staff'], true)), Rule::in(array_keys(BoardSchema::departments()))], 'active' => 'nullable|boolean']);
        $active = $request->boolean('active');
        if ($user->id === $request->user()->id && ($data['role'] !== 'admin' || ! $active)) {
            throw ValidationException::withMessages(['role' => 'You cannot remove your own administrator access.']);
        }
        DB::transaction(function () use ($user, $data, $active) {
            $department = in_array($data['role'], ['hod', 'staff'], true) ? $data['department'] : null;
            $user->update(['role' => $data['role'], 'department' => $department, 'active' => $active, 'approved_at' => $data['role'] === 'pending' ? null : now()]);
            $linked = StaffMember::where('user_id', $user->id)->first();
            if ($linked && ($linked->department !== $department || ! $active || $data['role'] === 'pending')) {
                $linked->update(['user_id' => null, 'active' => false]);
            }
            if ($department && $active && $data['role'] !== 'pending') {
                $member = StaffMember::where('department', $department)->where('normalized_name', mb_strtolower(trim($user->name)))->first();
                if ($member?->user_id && $member->user_id !== $user->id) {
                    throw ValidationException::withMessages(['department' => 'A different user already owns a staff record with this name in that department.']);
                }
                $member ??= new StaffMember(['department' => $department, 'normalized_name' => mb_strtolower(trim($user->name))]);
                $member->fill(['user_id' => $user->id, 'name' => $user->name, 'designation' => $user->designation ?: $member->designation, 'phone' => $user->phone ?: $member->phone, 'email' => str_ends_with($user->email, '@warehouse.local') ? $member->email : $user->email, 'active' => true])->save();
            }
            if (! $active || $data['role'] === 'pending') {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        });

        return back()->with('status', 'Department and access updated.');
    }
}
