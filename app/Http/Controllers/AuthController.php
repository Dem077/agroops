<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Realtime;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['username' => 'required|string|max:200', 'password' => 'required|string|max:255']);
        $credentials['username'] = Str::lower(trim($credentials['username']));
        $identifier = $credentials['username'];
        $username = ctype_digit($identifier) ? str_pad((string) (int) $identifier, 4, '0', STR_PAD_LEFT) : $identifier;
        $candidate = User::where('username', $username)->orWhere('staff_number', $username)->first();
        if (! $candidate) {
            $matches = User::whereRaw('LOWER(name) = ?', [$identifier])->limit(2)->get();
            $candidate = $matches->count() === 1 ? $matches->first() : null;
        }
        $key = ($candidate ? 'account-'.$candidate->id : $identifier).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['username' => 'Too many login attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }
        if (! ($candidate && Auth::attempt(['id' => $candidate->id, 'password' => $credentials['password'], 'active' => true], $request->boolean('remember')))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['username' => 'The username or password is incorrect.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        if (! auth()->user()->approved_at || auth()->user()->role === 'pending') {
            return redirect()->route('profile.edit');
        }
        if ($request->user()->must_change_password) {
            return redirect()->route('profile.edit')->with('status', 'Please change your initial password before continuing.');
        }

        return redirect()->intended(route('board'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        if (is_string($request->input('push_endpoint'))) {
            PushSubscription::where('user_id', $request->user()->id)
                ->where('endpoint_hash', hash('sha256', $request->input('push_endpoint')))->delete();
        }
        Cache::forget('staff-online:'.$request->user()->id);
        Realtime::presence($request->user()->id, false);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
