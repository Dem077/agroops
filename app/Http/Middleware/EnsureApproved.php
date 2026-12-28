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

        return $next($request);
    }
}
