<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)]]);
        $firstLogin = $request->user()->must_change_password;
        $request->user()->update(['password' => $data['password'], 'must_change_password' => false]);
        DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        $request->session()->regenerate();

        return ($firstLogin ? redirect()->route('board') : back())->with('status', 'Password changed. Other device sessions have been signed out.');
    }
}
