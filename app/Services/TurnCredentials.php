<?php

namespace App\Services;

use App\Models\User;

class TurnCredentials
{
    public function forUser(User $user): array
    {
        $host = config('warehouse.turn.host');
        $secret = config('warehouse.turn.secret');
        $ttl = max(600, min(86400, (int) config('warehouse.turn.ttl', 3600)));
        $servers = array_values(array_filter(config('warehouse.ice_servers', []), fn (array $server): bool => ! isset($server['credential'])));
        if ($host) {
            $port = (int) config('warehouse.turn.port', 3478);
            $servers[] = ['urls' => ['stun:'.$host.':'.$port]];
            if ($secret) {
                $username = (now()->timestamp + $ttl).':'.$user->id;
                $urls = ['turn:'.$host.':'.$port.'?transport=udp', 'turn:'.$host.':'.$port.'?transport=tcp'];
                if (config('warehouse.turn.tls_port')) {
                    $urls[] = 'turns:'.$host.':'.config('warehouse.turn.tls_port').'?transport=tcp';
                }
                $servers[] = ['urls' => $urls, 'username' => $username, 'credential' => base64_encode(hash_hmac('sha1', $username, $secret, true))];
            }
        }

        return ['iceServers' => $servers, 'ttl' => $ttl, 'relayConfigured' => (bool) ($host && $secret), 'iceTransportPolicy' => config('warehouse.turn.force_relay') ? 'relay' : 'all'];
    }
}
