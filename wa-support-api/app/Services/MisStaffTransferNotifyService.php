<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Asks MIS to email + WhatsApp the assignee when a chat is transferred.
 * If MIS WhatsApp fails, also tries sending from this WA Support Cloud API.
 */
class MisStaffTransferNotifyService
{
    public function __construct(
        protected WhatsAppCloudService $whatsapp
    ) {}

    /**
     * @return array{ok:bool,email?:array,whatsapp?:array,error?:string,wa_direct?:array}
     */
    public function notify(User $assignee, Conversation $conversation, User $transferredBy, ?string $reason = null): array
    {
        $misAdminId = (int) ($assignee->mis_admin_id ?? 0);
        if ($misAdminId < 1) {
            return ['ok' => false, 'error' => 'Assignee has no MIS staff id.'];
        }

        $url = (string) config('services.mis_staff_transfer_notify.url');
        $token = (string) config('services.mis_staff_auth.token');
        if ($url === '' || $token === '') {
            return ['ok' => false, 'error' => 'MIS transfer notify is not configured.'];
        }

        $base = rtrim((string) config('app.url'), '/');
        $openUrl = $base.'/c/'.$conversation->id;
        $loginUrl = $base.'/login';
        $by = $transferredBy->name ?: $transferredBy->email;
        $customer = trim((string) ($conversation->customer_name ?? ''));
        if ($customer === '') {
            $customer = 'a student';
        }
        $reason = is_string($reason) ? trim($reason) : '';

        try {
            $response = Http::timeout(25)
                ->acceptJson()
                ->withHeaders(['X-WA-Staff-Auth-Token' => $token])
                ->post($url, [
                    'token' => $token,
                    'mis_admin_id' => $misAdminId,
                    'conversation_id' => (int) $conversation->id,
                    'customer_phone' => (string) $conversation->phone,
                    'customer_name' => (string) ($conversation->customer_name ?? ''),
                    'transferred_by' => $by,
                    'transfer_reason' => $reason,
                    'open_url' => $openUrl,
                    'login_url' => $loginUrl,
                ]);
        } catch (\Throwable $e) {
            Log::warning('mis_transfer_notify.http_error', ['message' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'Could not reach MIS transfer notify.'];
        }

        $json = $response->json();
        if (! is_array($json)) {
            return ['ok' => false, 'error' => 'Invalid MIS notify response.'];
        }

        $waMis = is_array($json['whatsapp'] ?? null) ? $json['whatsapp'] : null;
        $email = is_array($json['email'] ?? null) ? $json['email'] : null;
        $waDirect = null;

        $misWaSent = ! empty($waMis['sent']);
        if (! $misWaSent) {
            $waDirect = $this->sendDirectWhatsApp(
                $assignee,
                $waMis,
                $by,
                $customer,
                $openUrl,
                $reason
            );
        }

        Log::info('mis_transfer_notify.result', [
            'conversation_id' => $conversation->id,
            'mis_admin_id' => $misAdminId,
            'ok' => ! empty($json['ok']),
            'email' => $email,
            'whatsapp' => $waMis,
            'wa_direct' => $waDirect,
        ]);

        $ok = ! empty($json['ok']) || ! empty($waDirect['sent']);

        return [
            'ok' => $ok,
            'email' => $email,
            'whatsapp' => $waMis,
            'wa_direct' => $waDirect,
            'error' => (string) ($json['error'] ?? ''),
        ];
    }

    /**
     * Backup WhatsApp to MIS staff number using this app's Cloud API + approved UTILITY templates.
     *
     * @param  array<string,mixed>|null  $waMis
     * @return array{sent:bool,method?:string,to?:string,error?:string}
     */
    protected function sendDirectWhatsApp(
        User $assignee,
        ?array $waMis,
        string $transferredBy,
        string $customerLabel,
        string $openUrl,
        string $reason = ''
    ): array {
        $to = preg_replace('/\D+/', '', (string) ($waMis['to'] ?? '')) ?? '';
        if ($to === '' || strlen($to) < 8) {
            $to = preg_replace('/\D+/', '', (string) ($assignee->phone ?? '')) ?? '';
        }
        if ($to === '' || strlen($to) < 8) {
            return [
                'sent' => false,
                'error' => 'No staff WhatsApp number available for direct send (MIS phone missing).',
            ];
        }

        $staffName = trim((string) ($assignee->name ?? ''));
        if ($staffName === '') {
            $staffName = 'there';
        }
        if ($customerLabel === '' || strcasecmp($customerLabel, 'a customer') === 0) {
            $customerLabel = 'a student';
        }

        // Ensure short Meta UTILITY template exists (Hello {{1}}, … assigned student {{2}} …).
        try {
            app(SmartTemplateService::class)->ensureStaffTransferTemplateOnMeta();
        } catch (\Throwable $e) {
            Log::warning('mis_transfer_notify.ensure_template_failed', ['message' => $e->getMessage()]);
        }

        $openUrlSafe = mb_substr(trim($openUrl), 0, 200);
        if ($openUrlSafe === '') {
            $openUrlSafe = rtrim((string) config('app.url'), '/').'/conversations';
        }

        // Prefer link template; until approved, staff_update keeps the open link in the note.
        $attempts = [
            [
                'name' => 'pcvc_staff_transfer_link',
                'language' => (string) (config('whatsapp.smart_templates.staff_transfer.language') ?: 'en'),
                'components' => [[
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => mb_substr($staffName, 0, 60)],
                        ['type' => 'text', 'text' => mb_substr($customerLabel, 0, 60)],
                        ['type' => 'text', 'text' => $openUrlSafe],
                    ],
                ]],
            ],
            [
                'name' => 'pcvc_staff_update',
                'language' => 'en',
                'components' => [[
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => mb_substr($staffName, 0, 60)],
                        ['type' => 'text', 'text' => mb_substr(
                            "Parrot Canada has assigned student {$customerLabel} to you. Please assist him accordingly. Open WA Support app or: {$openUrlSafe}",
                            0,
                            1000
                        )],
                    ],
                ]],
            ],
        ];

        $lastError = '';
        foreach ($attempts as $tpl) {
            try {
                $this->whatsapp->sendTemplate($to, $tpl['name'], $tpl['language'], $tpl['components']);

                return [
                    'sent' => true,
                    'method' => 'direct_'.$tpl['name'],
                    'to' => $to,
                ];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                Log::warning('mis_transfer_notify.direct_wa_failed', [
                    'template' => $tpl['name'],
                    'to' => $to,
                    'message' => $lastError,
                ]);
            }
        }

        return [
            'sent' => false,
            'to' => $to,
            'error' => $lastError !== '' ? $lastError : 'Direct WhatsApp send failed.',
        ];
    }
}
