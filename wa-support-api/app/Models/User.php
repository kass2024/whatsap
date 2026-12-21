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
     * MIS HQ superadmin (or director/secretary) — can access transferred chats.
     */
    public function isMisSuperadmin(): bool
    {
        $role = $this->normalizedMisRole();

        return in_array($role, ['superadmin', 'director', 'secretary'], true);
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
     * All chats: WA admin or MIS HQ leadership.
     * Other staff only see chats assigned to them.
     */
    public function canAccessTransferredChats(): bool
    {
        return $this->isAdmin() || $this->isMisSuperadmin();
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
