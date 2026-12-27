<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class AgentNotificationService
{
    public function __construct(
        protected FcmService $fcm
    ) {}

    public function notifyNewCustomerMessage(Conversation $conversation, string $preview): void
    {
        // Do not push archived threads to the app (web archive stays web-only until inbound reopens).
        if ($conversation->isArchived()) {
            return;
        }

        $adminOnly = app(AdminOnlyPhoneService::class);
        $restricted = $adminOnly->isRestricted($conversation->phone);
        // Only tokens saved on a logged-in account are used, so each device is notified
        // according to that account: admins for every chat, other staff only for chats assigned to them.
        // Devices registered without login via /api/push/register-device are not tied to an account
        // and would otherwise receive previews of chats that are not assigned to their user.
        $tokens = $this->tokensForConversation($conversation);

        $eligibleUsers = User::query()
            ->whereNotNull('fcm_token')
            ->count();
        $agentsWithToken = User::query()
            ->whereNotNull('fcm_token')
            ->whereIn('role', [UserRole::Agent, UserRole::Admin])
            ->count();

        Log::channel('webhook')->info('wa_support.fcm.notify_new_message', [
            'conversation_id' => $conversation->id,
            'phone' => $conversation->phone,
            'restricted_line' => $restricted,
            'assigned_to' => $conversation->assigned_to,
            'token_targets' => count($tokens),
            'users_with_any_fcm_token' => $eligibleUsers,
            'agents_or_admins_with_fcm_token' => $agentsWithToken,
            'preview_chars' => mb_strlen($preview),
        ]);

        if (count($tokens) === 0) {
            $hint = $restricted
                ? 'Only admins receive pushes for restricted numbers; ensure an admin logged in on the app once.'
                : ($conversation->assigned_to
                    ? 'Only the assignee + admins receive pushes for assigned threads.'
                    : 'No FCM tokens: open the mobile app once (registers without login via /api/push/register-device) or log in; ensure FCM_SERVICE_ACCOUNT_PATH is readable on the server.');
            Log::channel('webhook')->warning('wa_support.fcm.no_recipient_tokens', [
                'conversation_id' => $conversation->id,
                'phone' => $conversation->phone,
                'restricted_line' => $restricted,
                'assigned_to' => $conversation->assigned_to,
                'users_with_any_fcm_token' => $eligibleUsers,
                'hint' => $hint,
            ]);
            Log::channel('fcm')->warning('No FCM recipients for conversation', [
                'conversation_id' => $conversation->id,
                'users_with_fcm_token_in_db' => $eligibleUsers,
                'assigned_to' => $conversation->assigned_to,
                'restricted_line' => $restricted,
                'hint' => $hint,
            ]);
        }

        $this->fcm->sendToMany(
            $tokens,
            'New WhatsApp message',
            $preview,
            [
                'type' => 'new_message',
                'conversation_id' => (string) $conversation->id,
            ]
        );
    }

    public function notifyConversationAssigned(Conversation $conversation, User $agent, ?string $reason = null): void
    {
        $customer = trim((string) ($conversation->customer_name ?? ''));
        if ($customer === '') {
            $customer = 'a student';
        }
        $openUrl = rtrim((string) config('app.url'), '/').'/c/'.$conversation->id;
        $title = 'Student assigned to you';
        $body = 'Parrot Canada has assigned student '.$customer.' to you. Please assist him accordingly. Open WA Support app or: '.$openUrl;
        $reason = is_string($reason) ? trim($reason) : '';
        if ($reason !== '') {
            $body .= ' Reason: '.mb_substr($reason, 0, 120);
        }

        if ($agent->fcm_token) {
            $this->fcm->sendToToken(
                $agent->fcm_token,
                $title,
                $body,
                [
                    'type' => 'transferred',
                    'conversation_id' => (string) $conversation->id,
                    'transfer_reason' => $reason,
                    'open_url' => $openUrl,
                ]
            );
        }
    }

    /**
     * @return list<string>
     */
    protected function tokensForConversation(Conversation $conversation): array
    {
        $q = User::query()->whereNotNull('fcm_token');

        if (app(AdminOnlyPhoneService::class)->isRestricted($conversation->phone)) {
            return User::query()
                ->whereNotNull('fcm_token')
                ->get()
                ->filter(function (User $u) use ($conversation) {
                    if ($u->canAccessAdminOnlyPhones()) {
                        return true;
                    }

                    return $conversation->assigned_to !== null
                        && (int) $u->id === (int) $conversation->assigned_to;
                })
                ->pluck('fcm_token')
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        // Admins receive every chat. The secretary and other staff receive only chats assigned to them.
        return User::query()
            ->whereNotNull('fcm_token')
            ->get()
            ->filter(function (User $u) use ($conversation) {
                if ($u->canAccessTransferredChats()) {
                    return true;
                }

                return $conversation->assigned_to !== null
                    && (int) $u->id === (int) $conversation->assigned_to;
            })
            ->pluck('fcm_token')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
