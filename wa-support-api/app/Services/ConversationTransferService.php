<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ConversationTransferService
{
    public function __construct(
        protected AgentNotificationService $notifier,
        protected MisStaffTransferNotifyService $misNotify,
        protected AdminOnlyPhoneService $adminOnlyPhones
    ) {}

    /**
     * @return array{conversation:Conversation,notify:array<string,mixed>}
     */
    public function transfer(
        Conversation $conversation,
        ?int $assignedTo,
        User $actor,
        ?string $reason = null
    ): array {
        $reason = is_string($reason) ? trim($reason) : '';
        if ($reason === '') {
            $reason = null;
        } else {
            $reason = mb_substr($reason, 0, 500);
        }

        $assignee = null;
        if ($assignedTo !== null) {
            $assignee = User::query()->find($assignedTo);
            if (! $assignee) {
                throw ValidationException::withMessages([
                    'assigned_to' => 'Selected staff member was not found.',
                ]);
            }

            if (
                $this->adminOnlyPhones->isRestricted($conversation->phone)
                && ! $assignee->isAdmin()
                && ! $assignee->isMisSuperadmin()
            ) {
                throw ValidationException::withMessages([
                    'assigned_to' => 'This number is admin-only. Transfer to an administrator only.',
                ]);
            }

            // transfer_reason is optional (mobile app does not collect it).
        }

        $conversation->assigned_to = $assignedTo;
        $conversation->transfer_reason = $assignedTo ? $reason : null;
        $conversation->transferred_by = $assignedTo ? $actor->id : null;
        $conversation->transferred_at = $assignedTo ? now() : null;
        $conversation->save();
        $conversation->load(['assignedAgent', 'transferredByUser']);

        $notify = ['fcm' => false, 'mis' => null];

        if ($assignee) {
            try {
                $this->notifier->notifyConversationAssigned($conversation, $assignee, $reason);
                $notify['fcm'] = true;
            } catch (\Throwable $e) {
                Log::warning('transfer.fcm_failed', ['message' => $e->getMessage()]);
            }

            try {
                $notify['mis'] = $this->misNotify->notify($assignee, $conversation, $actor, $reason);
            } catch (\Throwable $e) {
                Log::warning('transfer.mis_notify_failed', ['message' => $e->getMessage()]);
                $notify['mis'] = ['ok' => false, 'error' => $e->getMessage()];
            }
        }

        return [
            'conversation' => $conversation->fresh()->load(['assignedAgent', 'transferredByUser']),
            'notify' => $notify,
        ];
    }
}
