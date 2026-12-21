<?php

/**
 * Resolve Firebase service account JSON path safely using config values.
 */

// Get from env ONCE (safe for config files)
$rawPath = $_ENV['FCM_SERVICE_ACCOUNT_PATH'] ?? $_SERVER['FCM_SERVICE_ACCOUNT_PATH'] ?? null;

$envHint = is_string($rawPath) && $rawPath !== '' ? $rawPath : null;
$resolved = null;

if ($envHint) {
    $p = trim($envHint);
    $isAbsolute = str_starts_with($p, '/') || (bool) preg_match('#^[A-Za-z]:[\\\\/]#', $p);

    // Prefer absolute candidates so PHP-FPM (different CWD) still finds the file.
    $candidates = array_unique(array_filter([
        $isAbsolute ? $p : null,
        ! $isAbsolute ? base_path($p) : null,
        ! $isAbsolute ? base_path(ltrim($p, '/\\')) : null,
        (str_ends_with($p, '.json')) ? storage_path('app/firebase/' . basename($p)) : null,
        (str_ends_with($p, '.json')) ? base_path('storage/app/firebase/' . basename($p)) : null,
        // Last resort: relative path only when it already points at a readable file.
        ! $isAbsolute ? $p : null,
    ]));

    foreach ($candidates as $candidate) {
        if (is_string($candidate) && $candidate !== '' && is_file($candidate) && is_readable($candidate)) {
            $resolved = $candidate;
            break;
        }
    }
}

return [
    'project_id' => $_ENV['FCM_PROJECT_ID'] ?? $_SERVER['FCM_PROJECT_ID'] ?? null,

    // FINAL resolved path (used by app)
    'service_account_path' => $resolved,

    // Just for debugging
    'service_account_env_hint' => $envHint,
];