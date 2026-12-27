<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'fcm_token',
        'mis_admin_id',
        'mis_role',
        'phone',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'role' => UserRole::class,
        'mis_admin_id' => 'integer',
    ];

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * MIS HQ superadmin (or director/secretary).
     */
    public function isMisSuperadmin(): bool
    {
        $role = $this->normalizedMisRole();

        return in_array($role, ['superadmin', 'director', 'secretary'], true);
    }

    /**
     * MIS secretary. The secretary account is stored with the WA admin role,
     * but it only sees chats assigned to it.
     */
    public function isSecretary(): bool
    {
        return $this->normalizedMisRole() === 'secretary';
    }

    /**
     * Exact MIS superadmin only (archive / unarchive on web).
     */
    public function isExactMisSuperadmin(): bool
    {
        return $this->normalizedMisRole() === 'superadmin';
    }

    /**
     * Archive / restore chats: MIS superadmin only.
     */
    public function canArchiveConversations(): bool
    {
        return $this->isExactMisSuperadmin();
    }

    /**
     * All chats: WA admin or MIS HQ leadership, except the secretary.
     * The secretary and other staff only see chats assigned to them.
     */
    public function canAccessTransferredChats(): bool
    {
        if ($this->isSecretary()) {
            return false;
        }

        return $this->isAdmin() || $this->isMisSuperadmin();
    }

    /**
     * Admin-only customer phones: admins and MIS HQ leadership, except the secretary.
     * A secretary can still open an admin-only chat that is assigned to them.
     */
    public function canAccessAdminOnlyPhones(): bool
    {
        return $this->canAccessTransferredChats();
    }

    protected function normalizedMisRole(): string
    {
        $role = strtolower(trim((string) ($this->mis_role ?? '')));

        return preg_replace('/[\s_\-]+/u', '', $role) ?? $role;
    }

    public function assignedConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'assigned_to');
    }
}
