<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Authenticates HQ MIS (cPanel) staff against mis.visaconsultantcanada.com
 * so the same credentials work in Parrot Support web + Android.
 */
class MisStaffAuthService
{
    /**
     * @return array{ok:bool,staff?:array<string,mixed>,error?:string}
     */
    public function attempt(string $login, string $password): array
    {
        $url = rtrim((string) config('services.mis_staff_auth.url'), '/');
        $token = (string) config('services.mis_staff_auth.token');

        if ($url === '' || $token === '') {
            return ['ok' => false, 'error' => 'MIS staff auth is not configured.'];
        }

        try {
            $response = Http::timeout(12)
                ->acceptJson()
                ->withHeaders(['X-WA-Staff-Auth-Token' => $token])
                ->post($url, [
                    'login' => $login,
                    'password' => $password,
                    'token' => $token,
                ]);
        } catch (\Throwable $e) {
            Log::warning('mis_staff_auth.http_error', ['message' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'Could not reach MIS staff auth.'];
        }

        $json = $response->json();
        if (! is_array($json)) {
            return ['ok' => false, 'error' => 'Invalid MIS auth response.'];
        }

        if (! $response->successful() || empty($json['ok'])) {
            return [
                'ok' => false,
                'error' => (string) ($json['error'] ?? 'Invalid MIS credentials.'),
            ];
        }

        $staff = is_array($json['staff'] ?? null) ? $json['staff'] : null;
        if ($staff === null || empty($staff['email'])) {
            return ['ok' => false, 'error' => 'MIS auth returned no staff profile.'];
        }

        return ['ok' => true, 'staff' => $staff];
    }
}
