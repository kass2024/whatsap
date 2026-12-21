<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Curated Meta templates for staff (e.g. after the 24h session expires).
 */
class SmartTemplateService
{
    /**
     * @return list<array<string,mixed>>
     */
    public function catalog(): array
    {
        $out = [];
        foreach (config('whatsapp.smart_templates', []) as $row) {
            if (! is_array($row) || empty($row['name'])) {
                continue;
            }
            if (! empty($row['hidden'])) {
                continue;
            }
            $headerType = strtoupper((string) ($row['header_type'] ?? ''));
            $out[] = [
                'key' => (string) ($row['key'] ?? $row['name']),
                'name' => (string) $row['name'],
                'language' => (string) ($row['language'] ?? 'en'),
                'label' => (string) ($row['label'] ?? $row['name']),
                'description' => (string) ($row['description'] ?? ''),
                'body_param_count' => (int) ($row['body_param_count'] ?? 0),
                'header_type' => $headerType !== '' ? $headerType : null,
                'requires_document' => $headerType === 'DOCUMENT',
                'requires_image' => $headerType === 'IMAGE',
            ];
        }

        return $out;
    }

    /**
     * @param  list<string>|null  $bodyParamTexts  When set, used as BODY {{1}}, {{2}}, … instead of defaults.
     * @return array{name:string,language:string,components:list<array<string,mixed>>}|null
     */
    public function resolve(
        string $key,
        Conversation $conversation,
        ?User $staff = null,
        ?string $documentMediaId = null,
        ?string $documentFilename = null,
        ?array $bodyParamTexts = null
    ): ?array {
        $cfg = config('whatsapp.smart_templates.'.$key);
        if (! is_array($cfg) || empty($cfg['name'])) {
            foreach (config('whatsapp.smart_templates', []) as $row) {
                if (is_array($row) && (string) ($row['key'] ?? '') === $key) {
                    $cfg = $row;
                    break;
                }
            }
        }
        if (! is_array($cfg) || empty($cfg['name'])) {
            return null;
        }

        $customer = trim((string) ($conversation->customer_name ?? ''));
        if ($customer === '') {
            $customer = 'there';
        } else {
            $parts = preg_split('/\s+/', $customer) ?: [];
            $customer = $parts[0] !== '' ? $parts[0] : $customer;
        }

        $staffName = trim((string) ($staff?->name ?? 'Parrot Canada Visa Support'));
        if ($staffName === '') {
            $staffName = 'Parrot Canada Visa Support';
        }

        $paramCount = (int) ($cfg['body_param_count'] ?? 0);
        $params = [];
        if (is_array($bodyParamTexts) && $bodyParamTexts !== []) {
            foreach (array_values($bodyParamTexts) as $i => $raw) {
                if ($i >= max($paramCount, count($bodyParamTexts))) {
                    break;
                }
                $params[] = ['type' => 'text', 'text' => $this->clipMessage((string) $raw)];
            }
        } else {
            if ($paramCount >= 1) {
                $params[] = ['type' => 'text', 'text' => $this->clip($customer)];
            }
            if ($paramCount >= 2) {
                $params[] = ['type' => 'text', 'text' => $this->clip($staffName)];
            }
        }

        $components = [];
        $headerType = strtoupper((string) ($cfg['header_type'] ?? ''));
        if ($headerType === 'DOCUMENT' || $headerType === 'IMAGE') {
            if ($documentMediaId === null || $documentMediaId === '') {
                return null;
            }
            $mediaKey = $headerType === 'IMAGE' ? 'image' : 'document';
            $mediaPayload = ['id' => $documentMediaId];
            if ($headerType === 'DOCUMENT' && $documentFilename !== null && $documentFilename !== '') {
                $mediaPayload['filename'] = $documentFilename;
            }
            $components[] = [
                'type' => 'header',
                'parameters' => [[
                    'type' => $mediaKey,
                    $mediaKey => $mediaPayload,
                ]],
            ];
        }

        if ($params !== []) {
            $components[] = [
                'type' => 'body',
                'parameters' => $params,
            ];
        }

        return [
            'name' => (string) $cfg['name'],
            'language' => (string) ($cfg['language'] ?? 'en'),
            'components' => $components,
        ];
    }

    /**
     * Create (or confirm) the Meta message template for staff follow-up.
     *
     * @return array{ok:bool,status?:string,error?:string,raw?:mixed}
     */
    public function ensureSessionFollowupTemplateOnMeta(): array
    {
        $waba = trim((string) config('whatsapp.business_id'));
        $token = trim((string) config('whatsapp.access_token'));
        $name = (string) (config('whatsapp.smart_templates.session_followup.name') ?: 'pcvc_staff_followup');
        $lang = (string) (config('whatsapp.smart_templates.session_followup.language') ?: 'en');

        if ($waba === '' || $token === '') {
            return ['ok' => false, 'error' => 'WhatsApp business id / token missing.'];
        }

        $version = config('whatsapp.graph_version', 'v21.0');
        $url = "https://graph.facebook.com/{$version}/{$waba}/message_templates";

        $payload = [
            'name' => $name,
            'language' => $lang,
            'category' => 'UTILITY',
            'components' => [
                [
                    'type' => 'BODY',
                    'text' => 'Hello {{1}}, this is {{2}} from Parrot Canada Visa Support. Your previous WhatsApp chat window has ended. Please reply to this message so our staff can continue assisting you.',
                    'example' => [
                        'body_text' => [['Alex', 'Parrot Canada Visa Support']],
                    ],
                ],
            ],
        ];

        try {
            $response = Http::timeout(30)
                ->withToken($token)
                ->acceptJson()
                ->post($url, $payload);
        } catch (\Throwable $e) {
            Log::warning('smart_template.meta_create_http', ['message' => $e->getMessage()]);

            return ['ok' => false, 'error' => $e->getMessage()];
        }

        $json = $response->json();
        if ($response->successful()) {
            return [
                'ok' => true,
                'status' => (string) ($json['status'] ?? 'SUBMITTED'),
                'raw' => $json,
            ];
        }

        $errMsg = is_array($json) ? (string) data_get($json, 'error.message', $response->body()) : $response->body();
        // Already exists is fine.
        if (stripos($errMsg, 'already exists') !== false || stripos($errMsg, 'duplicate') !== false) {
            return ['ok' => true, 'status' => 'EXISTS', 'error' => $errMsg, 'raw' => $json];
        }

        Log::warning('smart_template.meta_create_failed', [
            'status' => $response->status(),
            'body' => $json,
        ]);

        return ['ok' => false, 'error' => $errMsg, 'raw' => $json];
    }

    /**
     * Create (or confirm) Meta template with DOCUMENT header for staff document sharing.
     *
     * @return array{ok:bool,status?:string,error?:string,raw?:mixed}
     */
    public function ensureDocumentShareTemplateOnMeta(): array
    {
        $waba = trim((string) config('whatsapp.business_id'));
        $token = trim((string) config('whatsapp.access_token'));
        $name = (string) (config('whatsapp.smart_templates.document_share.name') ?: 'pcvc_document_share');
        $lang = (string) (config('whatsapp.smart_templates.document_share.language') ?: 'en');

        if ($waba === '' || $token === '') {
            return ['ok' => false, 'error' => 'WhatsApp business id / token missing.'];
        }

        $version = config('whatsapp.graph_version', 'v21.0');
        $url = "https://graph.facebook.com/{$version}/{$waba}/message_templates";

        $payload = [
            'name' => $name,
            'language' => $lang,
            'category' => 'UTILITY',
            'components' => [
                [
                    'type' => 'HEADER',
                    'format' => 'DOCUMENT',
                    'example' => [
                        'header_handle' => [],
                    ],
                ],
                [
                    'type' => 'BODY',
                    'text' => 'Hello {{1}}, please find the document from Parrot Canada Visa Support attached. Reply to this message if you need any clarification.',
                    'example' => [
                        'body_text' => [['Alex']],
                    ],
                ],
            ],
        ];

        try {
            $response = Http::timeout(30)
                ->withToken($token)
                ->acceptJson()
                ->post($url, $payload);
        } catch (\Throwable $e) {
            Log::warning('smart_template.document_meta_create_http', ['message' => $e->getMessage()]);

            return ['ok' => false, 'error' => $e->getMessage()];
        }

        $json = $response->json();
        if ($response->successful()) {
            return [
                'ok' => true,
                'status' => (string) ($json['status'] ?? 'SUBMITTED'),
                'raw' => $json,
            ];
        }

        $errMsg = is_array($json) ? (string) data_get($json, 'error.message', $response->body()) : $response->body();
        if (stripos($errMsg, 'already exists') !== false || stripos($errMsg, 'duplicate') !== false) {
            return ['ok' => true, 'status' => 'EXISTS', 'error' => $errMsg, 'raw' => $json];
        }

        Log::warning('smart_template.document_meta_create_failed', [
            'status' => $response->status(),
            'body' => $json,
        ]);

        return ['ok' => false, 'error' => $errMsg, 'raw' => $json];
    }

    /**
     * Create (or confirm) Meta UTILITY template for free-text staff outbound messages.
     *
     * @return array{ok:bool,status?:string,error?:string,raw?:mixed}
     */
    public function ensureOutboundTextTemplateOnMeta(): array
    {
        $waba = trim((string) config('whatsapp.business_id'));
        $token = trim((string) config('whatsapp.access_token'));
        $name = (string) (config('whatsapp.smart_templates.outbound_text.name') ?: 'pcvc_staff_update');
        $lang = (string) (config('whatsapp.smart_templates.outbound_text.language') ?: 'en');

        if ($waba === '' || $token === '') {
            return ['ok' => false, 'error' => 'WhatsApp business id / token missing.'];
        }

        $version = config('whatsapp.graph_version', 'v21.0');
        $url = "https://graph.facebook.com/{$version}/{$waba}/message_templates";

        $payload = [
            'name' => $name,
            'language' => $lang,
            'category' => 'UTILITY',
            // Prefer rejection over silent reclassification to Marketing.
            'allow_category_change' => false,
            'components' => [
                [
                    'type' => 'BODY',
                    // Utility-framed case update (not promotional). {{1}}=name {{2}}=staff note.
                    'text' => 'Hello {{1}}, this is a support update from Parrot Canada Visa Support about your existing inquiry. Our note: {{2}} Please reply so we can continue assisting you. Thank you.',
                    'example' => [
                        'body_text' => [['Alex', 'We reviewed your file and need one more document from you.']],
                    ],
                ],
            ],
        ];

        return $this->postMetaTemplate($url, $token, $payload, 'outbound_text');
    }

    /**
     * Short transfer assign alert for staff WhatsApp (with open link).
     * Body: Hello {{1}}, Parrot Canada has assigned student {{2}} to you. Please assist him accordingly. Open WA Support app or: {{3}}
     *
     * @return array{ok:bool,status?:string,error?:string,raw?:mixed}
     */
    public function ensureStaffTransferTemplateOnMeta(): array
    {
        $waba = trim((string) config('whatsapp.business_id'));
        $token = trim((string) config('whatsapp.access_token'));
        $name = (string) (config('whatsapp.smart_templates.staff_transfer.name') ?: 'pcvc_staff_transfer_link');
        $lang = (string) (config('whatsapp.smart_templates.staff_transfer.language') ?: 'en');

        if ($waba === '' || $token === '') {
            return ['ok' => false, 'error' => 'WhatsApp business id / token missing.'];
        }

        $version = config('whatsapp.graph_version', 'v21.0');
        $url = "https://graph.facebook.com/{$version}/{$waba}/message_templates";

        $payload = [
            'name' => $name,
            'language' => $lang,
            'category' => 'UTILITY',
            'allow_category_change' => false,
            'components' => [
                [
                    'type' => 'BODY',
                    // Meta disallows variables at the very start or end of the body.
                    'text' => 'Hello {{1}}, Parrot Canada has assigned student {{2}} to you. Please assist him accordingly. Open WA Support app or: {{3}} Thank you.',
                    'example' => [
                        'body_text' => [[
                            'Ukundabarezi Jean Methode',
                            'Bob',
                            'https://whatsapp.parrotcanada.site/c/161',
                        ]],
                    ],
                ],
            ],
        ];

        return $this->postMetaTemplate($url, $token, $payload, 'staff_transfer');
    }

    /**
     * @return array{ok:bool,status?:string,error?:string,raw?:mixed}
     */
    public function ensureImageShareTemplateOnMeta(): array
    {
        $waba = trim((string) config('whatsapp.business_id'));
        $token = trim((string) config('whatsapp.access_token'));
        $name = (string) (config('whatsapp.smart_templates.image_share.name') ?: 'pcvc_image_share');
        $lang = (string) (config('whatsapp.smart_templates.image_share.language') ?: 'en');

        if ($waba === '' || $token === '') {
            return ['ok' => false, 'error' => 'WhatsApp business id / token missing.'];
        }

        $version = config('whatsapp.graph_version', 'v21.0');
        $url = "https://graph.facebook.com/{$version}/{$waba}/message_templates";

        $payload = [
            'name' => $name,
            'language' => $lang,
            'category' => 'UTILITY',
            'components' => [
                [
                    'type' => 'HEADER',
                    'format' => 'IMAGE',
                    'example' => [
                        'header_handle' => [],
                    ],
                ],
                [
                    'type' => 'BODY',
                    'text' => 'Hello {{1}}, please see the image from Parrot Canada Visa Support. Reply if you need anything else.',
                    'example' => [
                        'body_text' => [['Alex']],
                    ],
                ],
            ],
        ];

        return $this->postMetaTemplate($url, $token, $payload, 'image_share');
    }

    /**
     * @param  array<string,mixed>  $payload
     * @return array{ok:bool,status?:string,error?:string,raw?:mixed}
     */
    protected function postMetaTemplate(string $url, string $token, array $payload, string $logKey): array
    {
        try {
            $response = Http::timeout(30)
                ->withToken($token)
                ->acceptJson()
                ->post($url, $payload);
        } catch (\Throwable $e) {
            Log::warning("smart_template.{$logKey}_meta_create_http", ['message' => $e->getMessage()]);

            return ['ok' => false, 'error' => $e->getMessage()];
        }

        $json = $response->json();
        if ($response->successful()) {
            return [
                'ok' => true,
                'status' => (string) ($json['status'] ?? 'SUBMITTED'),
                'raw' => $json,
            ];
        }

        $errMsg = is_array($json) ? (string) data_get($json, 'error.message', $response->body()) : $response->body();
        if (stripos($errMsg, 'already exists') !== false || stripos($errMsg, 'duplicate') !== false) {
            return ['ok' => true, 'status' => 'EXISTS', 'error' => $errMsg, 'raw' => $json];
        }

        Log::warning("smart_template.{$logKey}_meta_create_failed", [
            'status' => $response->status(),
            'body' => $json,
        ]);

        return ['ok' => false, 'error' => $errMsg, 'raw' => $json];
    }

    protected function clip(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (mb_strlen($text) > 60) {
            return mb_substr($text, 0, 57).'...';
        }

        return $text !== '' ? $text : 'there';
    }

    protected function clipMessage(string $text): string
    {
        $text = trim(preg_replace("/\r\n|\r|\n/u", "\n", $text) ?? $text);
        if ($text === '') {
            return 'Hello from Parrot Canada Visa Support.';
        }
        if (mb_strlen($text) > 1000) {
            return mb_substr($text, 0, 997).'...';
        }

        return $text;
    }
}
