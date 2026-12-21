<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Upsert a local Sanctum user from a verified MIS admins staff profile.
 */
class MisStaffUserProvisioner
{
    /**
     * @param  array<string,mixed>  $staff
     */
    public function provision(array $staff, string $plainPassword): User
    {
        $user = $this->findOrCreate($staff);
        $this->applyStaffProfile($user, $staff);
        // User model casts password as hashed — pass plaintext.
        $user->password = $plainPassword;
        $user->save();

        return $user;
    }

    /**
     * Ensure a local user exists for Transfer Chat without changing their password.
     *
     * @param  array<string,mixed>  $staff
     */
    public function ensureFromMisProfile(array $staff): User
    {
        $user = $this->findOrCreate($staff);
        $creating = ! $user->exists;
        $this->applyStaffProfile($user, $staff);
        if ($creating) {
            $user->password = Str::random(40);
        }
        $user->save();

        return $user->fresh() ?? $user;
    }

    /**
     * @param  array<string,mixed>  $staff
     */
    protected function findOrCreate(array $staff): User
    {
        $email = strtolower(trim((string) ($staff['email'] ?? '')));
        if ($email === '') {
            throw new \InvalidArgumentException('MIS staff profile has no email.');
        }

        $misAdminId = (int) ($staff['mis_admin_id'] ?? 0);

        /** @var User|null $user */
        $user = null;
        if ($misAdminId > 0) {
            $user = User::query()->where('mis_admin_id', $misAdminId)->first();
        }
        if (! $user) {
            $user = User::query()->where('email', $email)->first();
        }
        if (! $user) {
            $user = new User(['email' => $email]);
        }

        return $user;
    }

    /**
     * @param  array<string,mixed>  $staff
     */
    protected function applyStaffProfile(User $user, array $staff): void
    {
        $email = strtolower(trim((string) ($staff['email'] ?? '')));
        $name = trim((string) ($staff['name'] ?? 'Staff'));
        $waRole = strtolower(trim((string) ($staff['wa_role'] ?? 'agent'))) === 'admin'
            ? UserRole::Admin
            : UserRole::Agent;
        $misAdminId = (int) ($staff['mis_admin_id'] ?? 0);
        $misRole = trim((string) ($staff['mis_role'] ?? ''));
        $phone = trim((string) ($staff['phone'] ?? ''));

        $user->email = $email !== '' ? $email : $user->email;
        $user->name = $name !== '' ? $name : ($user->name ?: 'Staff');
        $user->role = $waRole;
        if ($misAdminId > 0) {
            $user->mis_admin_id = $misAdminId;
        }
        if ($misRole !== '') {
            $user->mis_role = $misRole;
        }
        if ($phone !== '') {
            $user->phone = $phone;
        }
    }
}
