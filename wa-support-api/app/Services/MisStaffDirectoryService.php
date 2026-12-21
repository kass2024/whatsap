<?php

namespace App\Services;

use App\Models\User;
use App\Support\MisTransferRole;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Loads HQ MIS admins for Transfer Chat and ensures local users exist.
 * Excludes MIS agents and company partner accounts.
 */
class MisStaffDirectoryService
{
    public function __construct(
        protected MisStaffUserProvisioner $provisioner
    ) {}

    /**
     * @return Collection<int, User>
     */
    public function transferCandidates(): Collection
    {
        $remote = $this->fetchMisStaff();
        if ($remote === []) {
            return User::query()
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'mis_admin_id', 'mis_role', 'phone'])
                ->filter(fn (User $u) => MisTransferRole::isEligible($u->mis_role))
                ->values();
        }

        $users = collect();
        foreach ($remote as $staff) {
            if (! MisTransferRole::isEligible($staff)) {
                continue;
            }
            try {
                $users->push($this->provisioner->ensureFromMisProfile($staff));
            } catch (\Throwable $e) {
                Log::warning('mis_staff_directory.provision_failed', [
                    'mis_admin_id' => $staff['mis_admin_id'] ?? null,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return $users
            ->unique('id')
            ->filter(fn (User $u) => MisTransferRole::isEligible($u->mis_role))
            ->sortBy(fn (User $u) => mb_strtolower($u->name))
            ->values();
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function fetchMisStaff(): array
    {
        $url = (string) config('services.mis_staff_list.url');
        $token = (string) config('services.mis_staff_auth.token');
        if ($url === '' || $token === '') {
            return [];
        }

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->withHeaders(['X-WA-Staff-Auth-Token' => $token])
                ->get($url, ['token' => $token]);
        } catch (\Throwable $e) {
            Log::warning('mis_staff_directory.http_error', ['message' => $e->getMessage()]);

            return [];
        }

        $json = $response->json();
        if (! is_array($json) || empty($json['ok']) || ! is_array($json['staff'] ?? null)) {
            Log::warning('mis_staff_directory.bad_response', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 400),
            ]);

            return [];
        }

        $out = [];
        foreach ($json['staff'] as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (! MisTransferRole::isEligible($row)) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }
}
