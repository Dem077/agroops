<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\AccountRequested;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class RegistrationController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email'))), 'username' => mb_strtolower(trim((string) $request->input('username')))]);
        $data = $request->validate(['name' => 'required|string|max:200', 'username' => 'required|string|min:3|max:50|alpha_dash:ascii|unique:users', 'email' => 'required|email:rfc|max:255|unique:users', 'password' => ['required', 'confirmed', Password::min(8)]]);
        $user = DB::transaction(function () use ($data) {
            $user = User::create([...$data, 'role' => 'pending', 'department' => null, 'approved_at' => null, 'active' => true]);
            foreach (User::where('role', 'admin')->where('active', true)->get() as $admin) {
                $admin->notify(new AccountRequested($user));
            }

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('profile.edit')->with('status', 'Profile created. Admin has been notified to approve your department and access.');
    }
}
