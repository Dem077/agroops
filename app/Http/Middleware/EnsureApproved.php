<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user?->active || ! $user?->approved_at || ! in_array($user->role, ['admin', 'hod', 'staff'], true)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Your account needs Admin approval before you can access the workspace.'], 403);
            }

            return redirect()->route('profile.edit')->with('status', 'Your account is waiting for Admin to assign your department and access.');
        }

        if ($user->must_change_password) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Change your initial password before using the workspace.', 'must_change_password' => true, 'redirect' => route('profile.edit')], 403)
                : redirect()->route('profile.edit')->with('status', 'Please change your initial password before continuing.');
        }

        return $next($request);
    }
}
