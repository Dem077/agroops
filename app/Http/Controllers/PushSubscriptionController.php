<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless(config('warehouse.push.public_key') && config('warehouse.push.private_key'), 503, 'Push notifications need server configuration.');
        $data = $request->validate([
            'endpoint' => 'required|string|url:https|max:2048',
            'keys' => 'required|array:p256dh,auth',
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}$/'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/'],
        ]);
        $host = strtolower(parse_url($data['endpoint'], PHP_URL_HOST) ?? '');
        $allowed = in_array($host, ['fcm.googleapis.com', 'android.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'], true)
            || str_ends_with($host, '.push.services.mozilla.com') || str_ends_with($host, '.notify.windows.com');
        if (! $allowed || parse_url($data['endpoint'], PHP_URL_USER) || parse_url($data['endpoint'], PHP_URL_PASS)
            || (parse_url($data['endpoint'], PHP_URL_PORT) && parse_url($data['endpoint'], PHP_URL_PORT) !== 443)) {
            throw ValidationException::withMessages(['endpoint' => 'Use the subscription provided by a supported browser push service.']);
        }
        $hash = hash('sha256', $data['endpoint']);
        if (! PushSubscription::where('user_id', $request->user()->id)->where('endpoint_hash', $hash)->exists()
            && PushSubscription::where('user_id', $request->user()->id)->count() >= 10) {
            throw ValidationException::withMessages(['endpoint' => 'Notifications are enabled on ten devices. Disable an old device before adding another.']);
        }
        PushSubscription::updateOrCreate(['endpoint_hash' => $hash], [
            'user_id' => $request->user()->id, 'endpoint' => $data['endpoint'],
            'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'],
        ]);

        return response()->json(['subscribed' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => 'required|string|max:2048']);
        PushSubscription::where('user_id', $request->user()->id)->where('endpoint_hash', hash('sha256', $data['endpoint']))->delete();

        return response()->json(['subscribed' => false]);
    }
}
