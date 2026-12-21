<?php

namespace App\Services;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FcmService
{
    public function sendToToken(string $token, string $title, string $body, array $data = []): bool
    {
        $projectId = config('fcm.project_id');
        $path = $this->resolveServiceAccountPath();

        if (!$this->isValidConfig($projectId, $path)) {
            return false;
        }

        $accessToken = $this->accessToken($path);

        if (!$accessToken) {
            Log::channel('fcm')->warning('FCM skipped: failed to get OAuth token');
            return false;
        }

        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        $payload = [
            'message' => [
                'token' => $token,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'data' => collect($data)->map(fn ($v) => (string) $v)->all(),
                'android' => [
                    'priority' => 'HIGH',
                    'notification' => [
                        'channel_id' => 'wa_support_alerts_v2',
                        'sound' => 'default',
                        'default_vibrate_timings' => true,
                        'notification_priority' => 'PRIORITY_HIGH',
                        'default_sound' => true,
                    ],
                ],
                'apns' => [
                    'payload' => [
                        'aps' => [
                            'sound' => 'default',
                        ],
                    ],
                ],
            ],
        ];

        try {
            Log::channel('fcm')->info('FCM request', [
                'token_prefix' => substr($token, 0, 14) . '…',
                'title' => $title,
                'project_id' => $projectId,
            ]);

            $response = Http::timeout(15)
                ->withToken($accessToken)
                ->acceptJson()
                ->post($url, $payload);

            if (!$response->successful()) {
                Log::channel('fcm')->error('FCM send failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return false;
            }

            Log::channel('fcm')->info('FCM message sent', [
                'message_id' => $response->json('name'),
            ]);

            return true;

        } catch (\Throwable $e) {
            Log::channel('fcm')->error('FCM exception', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function sendToMany(array $tokens, string $title, string $body, array $data = []): void
    {
        $tokens = array_values(array_unique(array_filter($tokens)));

        Log::channel('fcm')->info('FCM sendToMany', [
            'recipient_count' => count($tokens),
            'title' => $title,
        ]);

        if (empty($tokens)) {
            Log::channel('fcm')->warning('FCM skipped: no recipients');
            return;
        }

        foreach ($tokens as $token) {
            $this->sendToToken($token, $title, $body, $data);
        }
    }

    // =========================
    // 🔧 HELPERS (PRODUCTION SAFE)
    // =========================

    protected function resolveServiceAccountPath(): ?string
    {
        $path = config('fcm.service_account_path');

        // fallback (in case config cache breaks / path not resolved at boot)
        if (!$path) {
            $envPath = trim((string) ($_ENV['FCM_SERVICE_ACCOUNT_PATH']
                ?? $_SERVER['FCM_SERVICE_ACCOUNT_PATH']
                ?? env('FCM_SERVICE_ACCOUNT_PATH')
                ?? ''));

            if ($envPath !== '') {
                $candidates = array_unique(array_filter([
                    // Absolute paths must be used as-is (never base_path them).
                    str_starts_with($envPath, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $envPath) ? $envPath : null,
                    base_path($envPath),
                    base_path(ltrim($envPath, '/\\')),
                    storage_path('app/firebase/' . basename($envPath)),
                ]));

                foreach ($candidates as $candidate) {
                    if (is_string($candidate) && $candidate !== '' && is_file($candidate) && is_readable($candidate)) {
                        $path = $candidate;
                        break;
                    }
                }
            }
        }

        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $path = trim($path);

        // Normalize relative config values to an absolute path for PHP-FPM.
        if (! str_starts_with($path, '/') && ! preg_match('#^[A-Za-z]:[\\\\/]#', $path)) {
            $absolute = base_path($path);
            if (is_file($absolute)) {
                return $absolute;
            }
        }

        return $path;
    }

    protected function isValidConfig(?string $projectId, ?string $path): bool
    {
        $valid = $projectId &&
                 $path &&
                 file_exists($path) &&
                 is_readable($path);

        if (!$valid) {
            Log::channel('fcm')->warning('FCM skipped: configuration error', [
                'project_id' => $projectId,
                'path' => $path,
                'file_exists' => $path ? file_exists($path) : false,
                'readable' => $path ? is_readable($path) : false,
            ]);
        }

        return $valid;
    }

    protected function accessToken(string $path): ?string
    {
        try {
            $json = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

            $credentials = new ServiceAccountCredentials(
                ['https://www.googleapis.com/auth/firebase.messaging'],
                $json
            );

            $handler = HttpHandlerFactory::build();
            $token = $credentials->fetchAuthToken($handler);

            return $token['access_token'] ?? null;

        } catch (\Throwable $e) {
            Log::channel('fcm')->error('FCM auth failed', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }
}