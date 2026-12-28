<?php

namespace App\Http\Controllers;

use App\Models\StaffMember;
use App\Models\User;
use App\Services\StaffRoster;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['name' => 'required|string|max:200', 'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users')->ignore($user->id)], 'designation' => 'nullable|string|max:120', 'phone' => ['nullable', 'string', 'max:50', 'regex:/^[+0-9() .\/,;-]+$/'], 'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048']);
        $oldAvatar = $user->avatar_path;
        $newAvatar = null;
        if ($request->hasFile('avatar')) {
            $newAvatar = $request->file('avatar')->store('avatars', 'local');
            $data['avatar_path'] = $newAvatar;
        }
        unset($data['avatar']);
        try {
            DB::transaction(function () use ($user, $data) {
                $user->update($data);
                $member = StaffMember::where('user_id', $user->id)->first();
                if ($member) {
                    $normalized = mb_strtolower(trim($user->name));
                    if (StaffMember::where('department', $member->department)->where('normalized_name', $normalized)->where('id', '!=', $member->id)->exists()) {
                        throw ValidationException::withMessages(['name' => 'Another staff record in your department has that name. Contact your HOD.']);
                    }
                    $oldName = $member->name;
                    $member->update(['name' => $user->name, 'normalized_name' => $normalized, 'email' => $user->email, 'phone' => $user->phone, 'designation' => $user->designation]);
                    app(StaffRoster::class)->rename($member->department, $oldName, $user->name);
                }
            });
        } catch (\Throwable $exception) {
            if ($newAvatar) {
                Storage::disk('local')->delete($newAvatar);
            }throw $exception;
        }
        if ($newAvatar && $oldAvatar) {
            Storage::disk('local')->delete($oldAvatar);
        }

        return back()->with('status', 'Profile saved.');
    }

    public function avatar(Request $request, User $user): BinaryFileResponse
    {
        abort_unless($request->user()->id === $user->id || ($request->user()->active && $request->user()->approved_at && in_array($request->user()->role, ['admin', 'hod', 'staff'], true)), 403);
        abort_unless($user->avatar_path && Storage::disk('local')->exists($user->avatar_path), 404);

        return response()->file(Storage::disk('local')->path($user->avatar_path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
