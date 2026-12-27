<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Conversation;
use App\Models\User;
use App\Services\AdminOnlyPhoneService;

trait AuthorizesConversationAccess
{
    /**
     * Admins (WA admin and MIS HQ leadership, except the secretary) see every chat.
     * The secretary and other staff see only chats assigned to them.
     * Admin-only customer phones remain restricted to users who can see every chat,
     * unless that admin-only chat is assigned to the current user.
     */
    protected function authorizeConversationAccess(User $user, Conversation $conversation): void
    {
        $adminOnly = app(AdminOnlyPhoneService::class)->isRestricted($conversation->phone);
        $assignedToUser = $conversation->assigned_to !== null
            && (int) $conversation->assigned_to === (int) $user->id;
        if ($adminOnly && ! $user->canAccessAdminOnlyPhones() && ! $assignedToUser) {
            abort(403, 'This conversation is restricted.');
        }

        if ($user->canAccessTransferredChats()) {
            return;
        }

        if ($conversation->assigned_to !== null
            && (int) $conversation->assigned_to === (int) $user->id) {
            return;
        }

        abort(403, 'This chat is not assigned to you.');
    }

    /**
     * Whether this user may see the conversation at all.
     */
    protected function userCanViewConversation(User $user, Conversation $conversation): bool
    {
        try {
            $this->authorizeConversationAccess($user, $conversation);

            return true;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return false;
        }
    }

    /**
     * Mobile/API access: archived (web) chats are hidden — same as missing.
     */
    protected function authorizeApiConversationAccess(User $user, Conversation $conversation): void
    {
        if ($conversation->isArchived()) {
            abort(404, 'Conversation not found.');
        }

        $this->authorizeConversationAccess($user, $conversation);
    }

    /**
     * Whether the user may reply / send on this conversation (same as view access).
     */
    protected function userCanReplyToConversation(User $user, Conversation $conversation): bool
    {
        try {
            $this->authorizeConversationAccess($user, $conversation);

            return true;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return false;
        }
    }
}
