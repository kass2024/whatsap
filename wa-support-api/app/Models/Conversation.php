<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $fillable = [
        'phone',
        'customer_name',
        'last_customer_message_at',
        'assigned_to',
        'transfer_reason',
        'transferred_by',
        'transferred_at',
        'status',
        'last_message_at',
        'last_message_preview',
        'unread_count',
    ];

    protected $casts = [
        'last_customer_message_at' => 'datetime',
        'last_message_at' => 'datetime',
        'transferred_at' => 'datetime',
    ];

    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function transferredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function isArchived(): bool
    {
        return (string) ($this->status ?? '') === 'archived';
    }

    /**
     * Active inbox threads (excludes web-archived chats).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActiveInbox($query)
    {
        return $query->where(function ($w) {
            $w->whereNull('status')->orWhere('status', '!=', 'archived');
        });
    }
}
